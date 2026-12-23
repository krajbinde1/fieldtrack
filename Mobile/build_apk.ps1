#Requires -Version 5.1
<#
    Builds the private release APK.

    Before building, the version in pubspec.yaml is raised above both the local
    version and the version published at https://skillnexus.codevizor.com/api/app-version:
    the patch number of the higher version name goes up by one, and the build
    number becomes the higher of the two build numbers plus one. With local and
    production both at 1.0.16+26 the next build is 1.0.17+27.

    After building, the APK's package ID, version name, version code and signing
    certificate are checked. The script exits with an error if any check fails.

    -DryRun shows the version that would be used and changes nothing.
#>
param(
    [switch]$DryRun
)

$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

$productionVersionUrl = 'https://skillnexus.codevizor.com/api/app-version'
$expectedPackageId = 'com.param.fieldtrack'
# SHA-256 of the signing certificate used by every installed private APK.
$expectedSignerSha256 = 'ce49be6ef85e653418464d8fab5e5efb26169c7689b1ef518194f10be6bda539'

$root = $PSScriptRoot
if ([string]::IsNullOrWhiteSpace($root)) {
    $root = Split-Path -Parent $MyInvocation.MyCommand.Path
}
Set-Location $root

function ConvertTo-VersionParts([string]$name) {
    $match = [regex]::Match($name.Trim(), '^(?<major>\d+)\.(?<minor>\d+)\.(?<patch>\d+)$')
    if (-not $match.Success) {
        throw "Version name '$name' is not in major.minor.patch form."
    }
    return [pscustomobject]@{
        Major = [int]$match.Groups['major'].Value
        Minor = [int]$match.Groups['minor'].Value
        Patch = [int]$match.Groups['patch'].Value
    }
}

function Compare-VersionName([string]$left, [string]$right) {
    $a = ConvertTo-VersionParts $left
    $b = ConvertTo-VersionParts $right
    foreach ($part in 'Major', 'Minor', 'Patch') {
        if ($a.$part -ne $b.$part) {
            return [Math]::Sign($a.$part - $b.$part)
        }
    }
    return 0
}

function Read-LocalVersion([string]$path) {
    $text = [System.IO.File]::ReadAllText($path)
    $lines = [regex]::Matches($text, '(?m)^version:\s*(?<name>\d+\.\d+\.\d+)\+(?<build>\d+)\s*$')
    if ($lines.Count -ne 1) {
        throw 'pubspec.yaml must contain exactly one line like version: 1.0.7+8.'
    }
    return [pscustomobject]@{
        Text  = $text
        Name  = $lines[0].Groups['name'].Value
        Build = [int]$lines[0].Groups['build'].Value
    }
}

function Read-ProductionVersion([string]$url) {
    try {
        [Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12
        $response = Invoke-RestMethod -Uri $url -Method Get -TimeoutSec 30 -UseBasicParsing
    }
    catch {
        throw "Could not read the production version from $url. $($_.Exception.Message)"
    }
    if ($null -eq $response -or -not $response.success) {
        throw "The production version endpoint $url did not return a successful response."
    }
    $name = "$($response.latest_version)".Trim()
    $build = 0
    if (-not [int]::TryParse("$($response.latest_build)", [ref]$build) -or $build -lt 1) {
        throw "The production version endpoint returned an invalid build number '$($response.latest_build)'."
    }
    ConvertTo-VersionParts $name | Out-Null
    return [pscustomobject]@{ Name = $name; Build = $build }
}

function Get-NextVersion($local, $production) {
    $higherName = if ((Compare-VersionName $local.Name $production.Name) -ge 0) { $local.Name } else { $production.Name }
    $parts = ConvertTo-VersionParts $higherName
    return [pscustomobject]@{
        Name  = '{0}.{1}.{2}' -f $parts.Major, $parts.Minor, ($parts.Patch + 1)
        Build = [Math]::Max($local.Build, $production.Build) + 1
    }
}

function Assert-GradleUsesFlutterVersion([string]$projectRoot) {
    $gradlePath = Join-Path $projectRoot 'android\app\build.gradle.kts'
    if (-not (Test-Path -LiteralPath $gradlePath)) {
        throw "android\app\build.gradle.kts was not found."
    }
    $gradle = [System.IO.File]::ReadAllText($gradlePath)
    if ($gradle -notmatch '(?m)^\s*versionCode\s*=\s*flutter\.versionCode\s*$' -or
        $gradle -notmatch '(?m)^\s*versionName\s*=\s*flutter\.versionName\s*$') {
        throw 'android\app\build.gradle.kts must take versionCode and versionName from Flutter so the pubspec.yaml version is used.'
    }
    if ($gradle -match '(?m)^\s*version(Code|Name)\s*=\s*"?\d') {
        throw 'android\app\build.gradle.kts sets a fixed version, which would override pubspec.yaml.'
    }
    if ($gradle -notmatch [regex]::Escape("applicationId = `"$expectedPackageId`"")) {
        throw "android\app\build.gradle.kts no longer uses the private package ID $expectedPackageId."
    }
    foreach ($manifest in Get-ChildItem -LiteralPath (Join-Path $projectRoot 'android\app\src') -Recurse -Filter 'AndroidManifest.xml') {
        if ([System.IO.File]::ReadAllText($manifest.FullName) -match 'android:version(Code|Name)') {
            throw "$($manifest.FullName) sets a version that would override pubspec.yaml."
        }
    }
}

function Find-BuildTool([string]$name) {
    $sdkRoots = @($env:ANDROID_HOME, $env:ANDROID_SDK_ROOT, (Join-Path $env:LOCALAPPDATA 'Android\Sdk')) |
        Where-Object { -not [string]::IsNullOrWhiteSpace($_) -and (Test-Path -LiteralPath (Join-Path $_ 'build-tools')) }
    foreach ($sdk in $sdkRoots) {
        $candidates = Get-ChildItem -LiteralPath (Join-Path $sdk 'build-tools') -Directory |
            Sort-Object { try { [version]$_.Name } catch { [version]'0.0' } } -Descending
        foreach ($dir in $candidates) {
            $tool = Join-Path $dir.FullName $name
            if (Test-Path -LiteralPath $tool) {
                return $tool
            }
        }
    }
    throw "$name was not found in the Android SDK build-tools. The APK version cannot be verified."
}

$pubspecPath = Join-Path $root 'pubspec.yaml'
if (-not (Test-Path -LiteralPath $pubspecPath)) {
    throw "pubspec.yaml was not found in $root"
}

if (-not (Get-Command flutter -ErrorAction SilentlyContinue)) {
    throw 'flutter is not on PATH.'
}

$mutex = New-Object System.Threading.Mutex($false, 'Local\ParamFieldTrackReleaseApk')
$locked = $false
try {
    try {
        $locked = $mutex.WaitOne([TimeSpan]::FromMinutes(30))
    }
    catch [System.Threading.AbandonedMutexException] {
        $locked = $true
    }
    if (-not $locked) {
        throw 'Another release APK build is still running. Wait for it to finish so the build number stays unique.'
    }

    $local = Read-LocalVersion $pubspecPath
    $production = Read-ProductionVersion $productionVersionUrl
    $next = Get-NextVersion $local $production
    $versionName = $next.Name
    $newBuild = $next.Build

    if ((Compare-VersionName $versionName $local.Name) -le 0 -or (Compare-VersionName $versionName $production.Name) -le 0 -or
        $newBuild -le $local.Build -or $newBuild -le $production.Build) {
        throw "The computed version $versionName+$newBuild is not above the local and production versions."
    }

    Assert-GradleUsesFlutterVersion $root

    Write-Host ""
    Write-Host "Previous local version: $($local.Name)+$($local.Build)"
    Write-Host "Production version:     $($production.Name)+$($production.Build)"
    Write-Host "New version:            $versionName"
    Write-Host "New build number:       $newBuild"

    if ($DryRun) {
        Write-Host ""
        Write-Host 'Dry run: pubspec.yaml was not changed and no APK was built.'
        exit 0
    }

    $utf8 = New-Object System.Text.UTF8Encoding $false
    $updated = [regex]::Replace(
        $local.Text,
        '(?m)^version:\s*\d+\.\d+\.\d+\+\d+\s*$',
        "version: $versionName+$newBuild",
        1)

    $temporary = "$pubspecPath.tmp"
    [System.IO.File]::WriteAllText($temporary, $updated, $utf8)
    Move-Item -LiteralPath $temporary -Destination $pubspecPath -Force

    $written = Read-LocalVersion $pubspecPath
    if ($written.Name -ne $versionName -or $written.Build -ne $newBuild) {
        throw 'pubspec.yaml does not contain the new version. The APK was not built.'
    }

    Write-Host ""
    Write-Host "Building release APK..."

    & flutter build apk --flavor private --dart-define=SKILLNEXUS_DISTRIBUTION=private --release --build-name=$versionName --build-number=$newBuild
    if ($LASTEXITCODE -ne 0) {
        throw "flutter build apk failed with exit code $LASTEXITCODE. Version $versionName+$newBuild is reserved in pubspec.yaml."
    }

    $apk = Join-Path $root 'build\app\outputs\flutter-apk\app-private-release.apk'
    if (-not (Test-Path -LiteralPath $apk)) {
        throw "The build finished, but the APK was not found at $apk"
    }

    $localProperties = Join-Path $root 'android\local.properties'
    if (Test-Path -LiteralPath $localProperties) {
        $properties = [System.IO.File]::ReadAllText($localProperties)
        if ($properties -notmatch "(?m)^flutter\.versionName=$([regex]::Escape($versionName))\s*$" -or
            $properties -notmatch "(?m)^flutter\.versionCode=$newBuild\s*$") {
            throw "android\local.properties does not carry version $versionName+$newBuild. Do not distribute this APK."
        }
    }

    $aapt = Find-BuildTool 'aapt.exe'
    $badging = & $aapt dump badging $apk 2>&1 | Select-Object -First 1
    $package = [regex]::Match("$badging", "package: name='(?<id>[^']+)' versionCode='(?<code>\d+)' versionName='(?<name>[^']+)'")
    if (-not $package.Success) {
        throw "Could not read the version metadata of $apk. Do not distribute this APK."
    }
    $apkPackage = $package.Groups['id'].Value
    $apkCode = [int]$package.Groups['code'].Value
    $apkName = $package.Groups['name'].Value
    if ($apkPackage -ne $expectedPackageId -or $apkName -ne $versionName -or $apkCode -ne $newBuild) {
        throw "APK version check failed: found $apkPackage $apkName ($apkCode), expected $expectedPackageId $versionName ($newBuild). Do not distribute this APK."
    }

    $apksigner = Find-BuildTool 'apksigner.bat'
    $signerOutput = & $apksigner verify --print-certs $apk 2>&1
    if ($LASTEXITCODE -ne 0) {
        throw "apksigner could not verify $apk. Do not distribute this APK."
    }
    $signer = [regex]::Match(($signerOutput -join "`n"), 'certificate SHA-256 digest:\s*(?<digest>[0-9a-fA-F]{64})')
    if (-not $signer.Success -or $signer.Groups['digest'].Value.ToLowerInvariant() -ne $expectedSignerSha256) {
        throw 'The APK is not signed with the SkillNexus private release certificate. Do not distribute this APK.'
    }

    $sha256 = (Get-FileHash -LiteralPath $apk -Algorithm SHA256).Hash

    Write-Host ""
    Write-Host "Previous version: $($local.Name)+$($local.Build) (production $($production.Name)+$($production.Build))"
    Write-Host "New version:      $versionName"
    Write-Host "Build number:     $newBuild"
    Write-Host "Package ID:       $apkPackage (verified)"
    Write-Host "APK version:      $apkName ($apkCode) (verified)"
    Write-Host "Signing cert:     verified"
    Write-Host "APK:              $apk"
    Write-Host "SHA-256:          $sha256"
    exit 0
}
finally {
    if ($locked) {
        $mutex.ReleaseMutex() | Out-Null
    }
    $mutex.Dispose()
}
