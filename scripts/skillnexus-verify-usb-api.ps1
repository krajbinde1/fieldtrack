# Verifies Laravel on PC and API reachability from a USB device via adb reverse.
$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent

& "$PSScriptRoot\skillnexus-usb-adb-reverse.ps1"

$base = 'http://127.0.0.1:8000/api'
Write-Host "PC -> $base/app-version"
$version = Invoke-RestMethod -Uri "$base/app-version" -Method Get
$version | ConvertTo-Json -Compress | Write-Host

$adbCmd = Get-Command adb -ErrorAction SilentlyContinue
$adb = if ($adbCmd) { $adbCmd.Source } else { $null }
if (-not $adb -or -not (Test-Path $adb)) {
    $adb = "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe"
}
if (Test-Path $adb) {
    Write-Host 'Device -> http://127.0.0.1:8000/api/app-version (via adb reverse)'
    $raw = & $adb shell curl -sf "http://127.0.0.1:8000/api/app-version" 2>$null
    if ($LASTEXITCODE -eq 0 -and $raw) {
        Write-Host $raw
    } else {
        Write-Host 'Device curl unavailable; adb reverse is set — use the mobile app to confirm.'
    }
}

$loginBody = @{
    login_id = 'fielddirector'
    password = 'Director@123'
    device_id = 'usb-verify'
} | ConvertTo-Json

Write-Host 'PC login + dashboard (Director)'
$login = Invoke-RestMethod -Uri "$base/login" -Method Post -Body $loginBody -ContentType 'application/json'
$token = $login.token
if (-not $token) { throw 'Login failed: no token' }
$headers = @{ Authorization = "Bearer $token" }
$dash = Invoke-RestMethod -Uri "$base/dashboard" -Method Get -Headers $headers
Write-Host ("Dashboard OK; role={0}" -f $login.user.role)