#Requires -Version 5.1
<#
    Builds the private release APK.

    pubspec.yaml is the authoritative version source. Each manual run increments
    the patch version and build number once, then builds that version.
    The next release after 1.0.20+30 is 1.0.21+31.

    If the build or verification fails, the previous pubspec.yaml version is restored.
    After a successful build, the distributable file is written as skillnexus-latest.apk.

    After building, the APK's package ID, version name, version code and signing
    certificate are checked. The script exits with an error if any check fails.

    APK upload, server-side version configuration and Force Update stay manual.

    -DryRun shows the version that would be built and changes nothing.
#>
param(
    [switch]$DryRun
)

$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

$expectedPackageId = 'com.param.fieldtrack'
# SHA-256 of the signing certificate used by every installed private APK.
$expectedSignerSha256 = 'ce49be6ef85e653418464d8fab5e5efb26169c7689b1ef518194f10be6bda539'

$root = $PSScriptRoot
if ([string]::IsNullOrWhiteSpace($root)) {
    $root = Split-Path -Parent $MyInvocation.MyCommand.Path
}
Set-Location $root

function Read-LocalVersion([string]$path) {
    $text = [System.IO.File]::ReadAllText($path)
    $lines = [regex]::Matches($text, '(?m)^version:\s*(?<name>\d+\.\d+\.\d+)\+(?<build>\d+)\s*$')
    if ($lines.Count -ne 1) {
        throw 'pubspec.yaml must contain exactly one line like version: 1.0.7+8.'
    }
    return [pscustomobject]@{
        Name  = $lines[0].Groups['name'].Value
        Build = [int]$lines[0].Groups['build'].Value
        Text  = $text
    }
}

function Get-NextReleaseVersion([string]$name, [int]$build) {
    $parts = $name.Split('.')
    if ($parts.Count -ne 3) {
        throw "pubspec.yaml version $name is not a patch-incrementable version."
    }
    $patch = [int]$parts[2] + 1
    return [pscustomobject]@{
        Name  = '{0}.{1}.{2}' -f $parts[0], $parts[1], $patch
        Build = $build + 1
    }
}

function Write-LocalVersion([string]$path, [string]$originalText, [string]$name, [int]$build) {
    $updated = [regex]::Replace(
        $originalText,
        '(?m)^version:\s*\d+\.\d+\.\d+\+\d+\s*$',
        "version: $name+$build",
        1
    )
    if ($updated -eq $originalText) {
        throw 'pubspec.yaml version line could not be updated.'
    }
    $utf8 = New-Object System.Text.UTF8Encoding $false
    [System.IO.File]::WriteAllText($path, $updated, $utf8)
}

function Restore-LocalVersion([string]$path, [string]$originalText) {
    $utf8 = New-Object System.Text.UTF8Encoding $false
    [System.IO.File]::WriteAllText($path, $originalText, $utf8)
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
$versionWritten = $false
$buildSucceeded = $false
$originalPubspec = $null
try {
    try {
        $locked = $mutex.WaitOne([TimeSpan]::FromMinutes(30))
    }
    catch [System.Threading.AbandonedMutexException] {
        $locked = $true
    }
    if (-not $locked) {
        throw 'Another release APK build is still running. Wait for it to finish.'
    }

    $local = Read-LocalVersion $pubspecPath
    $originalPubspec = $local.Text
    $next = Get-NextReleaseVersion $local.Name $local.Build
    $versionName = $next.Name
    $buildNumber = $next.Build

    Assert-GradleUsesFlutterVersion $root

    Write-Host ""
    Write-Host "Current:       $($local.Name)+$($local.Build)"
    Write-Host "Version:       $versionName"
    Write-Host "Build number:  $buildNumber"
    Write-Host "Output:        build\app\outputs\flutter-apk\skillnexus-latest.apk"

    if ($DryRun) {
        Write-Host ""
        Write-Host 'Dry run: pubspec.yaml was not changed and no APK was built.'
        exit 0
    }

    if (-not $versionWritten) {
        Write-LocalVersion $pubspecPath $originalPubspec $versionName $buildNumber
        $versionWritten = $true
    }

    $written = Read-LocalVersion $pubspecPath
    if ($written.Name -ne $versionName -or $written.Build -ne $buildNumber) {
        throw "pubspec.yaml was not updated to $versionName+$buildNumber."
    }

    Write-Host ""
    Write-Host "Building release APK..."

    & flutter build apk --flavor private --dart-define=SKILLNEXUS_DISTRIBUTION=private --release --build-name=$versionName --build-number=$buildNumber
    if ($LASTEXITCODE -ne 0) {
        throw "flutter build apk failed with exit code $LASTEXITCODE."
    }

    $apk = Join-Path $root 'build\app\outputs\flutter-apk\app-private-release.apk'
    if (-not (Test-Path -LiteralPath $apk)) {
        throw "The build finished, but the APK was not found at $apk"
    }

    $localProperties = Join-Path $root 'android\local.properties'
    if (Test-Path -LiteralPath $localProperties) {
        $properties = [System.IO.File]::ReadAllText($localProperties)
        if ($properties -notmatch "(?m)^flutter\.versionName=$([regex]::Escape($versionName))\s*$" -or
            $properties -notmatch "(?m)^flutter\.versionCode=$buildNumber\s*$") {
            throw "android\local.properties does not carry version $versionName+$buildNumber. Do not distribute this APK."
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
    if ($apkPackage -ne $expectedPackageId -or $apkName -ne $versionName -or $apkCode -ne $buildNumber) {
        throw "APK version check failed: found $apkPackage $apkName ($apkCode), expected $expectedPackageId $versionName ($buildNumber). Do not distribute this APK."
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
    $distDir = Join-Path $root 'build\app\outputs\flutter-apk'
    $namedApk = Join-Path $distDir 'skillnexus-latest.apk'
    Copy-Item -LiteralPath $apk -Destination $namedApk -Force
    $namedSha = (Get-FileHash -LiteralPath $namedApk -Algorithm SHA256).Hash
    if ($namedSha -ne $sha256) {
        throw 'skillnexus-latest.apk does not match the verified release APK.'
    }

    $buildSucceeded = $true

    Write-Host ""
    Write-Host "Version:       $versionName"
    Write-Host "Build number:  $buildNumber"
    Write-Host "Package ID:    $apkPackage (verified)"
    Write-Host "APK version:   $apkName ($apkCode) (verified)"
    Write-Host "Signing cert:  verified"
    Write-Host "APK:           $namedApk"
    Write-Host "SHA-256:       $sha256"
    exit 0
}
catch {
    if ($versionWritten -and -not $buildSucceeded -and -not [string]::IsNullOrEmpty($originalPubspec)) {
        Restore-LocalVersion $pubspecPath $originalPubspec
        Write-Host ""
        Write-Host "Build failed. Restored pubspec.yaml to the previous version."
    }
    throw
}
finally {
    if ($locked) {
        $mutex.ReleaseMutex() | Out-Null
    }
    $mutex.Dispose()
}
