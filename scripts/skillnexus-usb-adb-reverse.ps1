# Forward device localhost:8000 to PC localhost:8000 (SkillNexus USB dev API).
$ErrorActionPreference = 'Stop'

function Find-Adb {
    $cmd = Get-Command adb -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }

    $candidates = @(
        "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe",
        "$env:USERPROFILE\Android\Sdk\platform-tools\adb.exe"
    )
    foreach ($path in $candidates) {
        if (Test-Path $path) { return $path }
    }

    $flutter = Get-Command flutter -ErrorAction SilentlyContinue
    if ($flutter) {
        $doctor = & flutter doctor -v 2>&1 | Out-String
        if ($doctor -match 'Android SDK at (.+)') {
            $sdk = $Matches[1].Trim()
            $adbPath = Join-Path $sdk 'platform-tools\adb.exe'
            if (Test-Path $adbPath) { return $adbPath }
        }
    }

    throw 'adb not found. Install Android platform-tools or add adb to PATH.'
}

$adb = Find-Adb
& $adb reverse tcp:8000 tcp:8000
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
& $adb reverse --list