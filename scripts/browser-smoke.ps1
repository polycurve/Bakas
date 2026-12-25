<#
.SYNOPSIS
    BAKAS browser-rendering smoke check (no extra dependencies).

.DESCRIPTION
    Uses headless Google Chrome to screenshot key public pages and verifies
    the app health endpoint. Designed for developer machines and CI agents
    that have Chrome installed (Windows, macOS, Linux paths auto-detected).

    Exit code 0 = all checks passed, 1 = at least one failure.

    Note: Chrome headless has a minimum window width (~500px), so the
    narrowest viewport here is 500px; true 360px layout is verified via DOM
    measurement (see docs/implementation/VISUAL_VERIFICATION.md).

.PARAMETER BaseUrl
    Application base URL. Default: http://bakas.test

.PARAMETER ChromePath
    Path to the Chrome executable. Auto-detected when omitted.

.PARAMETER OutDir
    Screenshot output directory. Default: $env:TEMP\bakas-browser-smoke
#>
param(
    [string]$BaseUrl = 'http://bakas.test',
    [string]$ChromePath = '',
    [string]$OutDir = ''
)

$ErrorActionPreference = 'Stop'
$failures = 0

function Report([string]$Name, [bool]$Ok, [string]$Detail = '') {
    $status = if ($Ok) { 'PASS' } else { 'FAIL' }
    Write-Output "[$status] $Name $Detail"
    if (-not $Ok) { $script:failures++ }
}

if ([string]::IsNullOrWhiteSpace($ChromePath)) {
    $candidates = @(
        'C:\Program Files\Google\Chrome\Application\chrome.exe',
        'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe',
        '/usr/bin/google-chrome',
        '/usr/bin/chromium',
        '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'
    )
    foreach ($candidate in $candidates) {
        if (Test-Path $candidate) { $ChromePath = $candidate; break }
    }
}
Report 'Chrome found' (-not [string]::IsNullOrWhiteSpace($ChromePath)) $ChromePath
if ([string]::IsNullOrWhiteSpace($ChromePath)) { exit 1 }

if ([string]::IsNullOrWhiteSpace($OutDir)) {
    $OutDir = Join-Path $env:TEMP 'bakas-browser-smoke'
}
New-Item -ItemType Directory -Force -Path $OutDir | Out-Null
$profileDir = Join-Path $OutDir 'chrome-profile'

# Health endpoint must report ok.
try {
    $health = Invoke-RestMethod -Uri "$BaseUrl/health" -TimeoutSec 15
    Report 'GET /health status ok' ($health.status -eq 'ok' -and $health.database -eq 'ok')
} catch {
    Report 'GET /health status ok' $false $_.Exception.Message
}

$pages = @(
    @{ Name = 'login-1280'; Url = "$BaseUrl/login"; Width = 1280; Height = 900 },
    @{ Name = 'login-500'; Url = "$BaseUrl/login"; Width = 500; Height = 800 },
    @{ Name = 'verify-1280'; Url = "$BaseUrl/slips/verify/0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef"; Width = 1280; Height = 900 }
)

foreach ($page in $pages) {
    $shot = Join-Path $OutDir ($page.Name + '.png')
    # Chrome writes progress to stderr; do not let $ErrorActionPreference
    # 'Stop' turn that into a terminating NativeCommandError.
    $prevPreference = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    & $ChromePath --headless=new --disable-gpu --hide-scrollbars --force-device-scale-factor=1 `
        --user-data-dir=$profileDir --window-size="$($page.Width),$($page.Height)" `
        --virtual-time-budget=8000 --screenshot=$shot $page.Url 2>$null | Out-Null
    $ErrorActionPreference = $prevPreference

    $ok = (Test-Path $shot) -and ((Get-Item $shot).Length -gt 5000)
    $size = if (Test-Path $shot) { (Get-Item $shot).Length } else { 0 }
    Report "screenshot $($page.Name)" $ok "bytes=$size path=$shot"
}

Remove-Item $profileDir -Recurse -Force -ErrorAction SilentlyContinue

if ($failures -gt 0) {
    Write-Output "browser-smoke: $failures check(s) failed"
    exit 1
}
Write-Output 'browser-smoke: all checks passed'
exit 0
