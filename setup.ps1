$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
if (Test-Path -LiteralPath '.env') { throw '.env already exists. Edit it directly to preserve your settings.' }
$token = Read-Host 'Telegram bot token'
$admin = Read-Host 'Telegram administrator numeric ID'
$domain = Read-Host 'Public domain (without https://)'
$username = Read-Host 'Bot username (without @)'
if ($token -notmatch '^[0-9]+:[A-Za-z0-9_-]+$' -or $admin -notmatch '^[0-9]+$') { throw 'Invalid token or ID.' }
if ($domain -notmatch '^[A-Za-z0-9][A-Za-z0-9.-]*\.[A-Za-z]{2,}$' -or $username -notmatch '^[A-Za-z0-9_]+$') { throw 'Invalid domain or username.' }
function New-SherlockSecret([int]$Size) {
    $bytes = New-Object byte[] $Size
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
    return ([BitConverter]::ToString($bytes)).Replace('-', '').ToLowerInvariant()
}
$lines = @(
    "BOT_TOKEN=$token", "ADMIN_ID=$admin", "APP_DOMAIN=$domain", "BOT_USERNAME=$username",
    "DB_PASSWORD=$(New-SherlockSecret 24)", "DB_ROOT_PASSWORD=$(New-SherlockSecret 32)",
    "PANEL_PASSWORD=$(New-SherlockSecret 24)", 'HTTP_PORT=8080'
)
[System.IO.File]::WriteAllLines((Join-Path $PSScriptRoot '.env'), $lines, (New-Object System.Text.UTF8Encoding($false)))
Write-Output 'Created .env. Web panel login is admin. Read PANEL_PASSWORD from .env.'
