<#
.SYNOPSIS
    BAKAS browser-rendering smoke check (content assertions + screenshots).

.DESCRIPTION
    Uses headless Google Chrome to screenshot key public pages and verify the
    app health endpoint and rendered DOM content on the landing, sign-in, and
    public slip-verification pages. When -AuthEmail is supplied, uses the
    locally installed agent-browser CLI to sign in (password + optional TOTP)
    and verify content on the role dashboard and an optional queue page.

    Exit code 0 = all checks passed, 1 = at least one failure.

    Note: Chrome headless has a minimum window width (~500px), so the
    narrowest viewport here is 500px; true 360px layout is verified via DOM
    measurement (see docs/implementation/VISUAL_VERIFICATION.md).

.PARAMETER BaseUrl
    Application base URL. Default: http://bakas.test

.PARAMETER ChromePath
    Path to the Chrome executable. Auto-detected when omitted.

.PARAMETER OutDir
    Screenshot/evidence output directory. Default: $env:TEMP\bakas-browser-smoke

.PARAMETER AuthEmail
    Optional synthetic account email for authenticated dashboard/queue checks.

.PARAMETER AuthPassword
    Password for -AuthEmail (never echoed in output).

.PARAMETER TotpSecret
    Base32 TOTP secret when the account requires two-factor verification.

.PARAMETER DashboardContains
    Expected visible text on the authenticated dashboard (default 'dashboard').

.PARAMETER QueuePath
    Optional authenticated path (e.g. /changes/queues/program-head) to check.

.PARAMETER QueueContains
    Expected visible text on the queue page when -QueuePath is supplied.
#>
param(
    [string]$BaseUrl = 'http://bakas.test',
    [string]$ChromePath = '',
    [string]$OutDir = '',
    [string]$AuthEmail = '',
    [string]$AuthPassword = '',
    [string]$TotpSecret = '',
    [string]$DashboardContains = 'dashboard',
    [string]$QueuePath = '',
    [string]$QueueContains = ''
)

$ErrorActionPreference = 'Stop'
$failures = 0

function Report([string]$Name, [bool]$Ok, [string]$Detail = '') {
    $status = if ($Ok) { 'PASS' } else { 'FAIL' }
    Write-Output "[$status] $Name $Detail"
    if (-not $Ok) { $script:failures++ }
}

function Invoke-AgentBrowser {
    param([string]$Session, [string[]]$AbArgs)
    $previous = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    $output = & agent-browser --session $Session @AbArgs 2>&1 | Out-String
    $code = $LASTEXITCODE
    $ErrorActionPreference = $previous
    return @{ Output = $output; Code = $code }
}

function Get-TotpCode {
    param([string]$Secret, [int]$StepSeconds = 30)
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'
    $clean = ($Secret.ToUpperInvariant() -replace '[^A-Z2-7]', '')
    $bits = ''
    foreach ($character in $clean.ToCharArray()) {
        $index = $alphabet.IndexOf($character)
        if ($index -ge 0) {
            $bits += [Convert]::ToString($index, 2).PadLeft(5, '0')
        }
    }
    $keyBytes = New-Object System.Collections.Generic.List[byte]
    for ($i = 0; $i + 8 -le $bits.Length; $i += 8) {
        $keyBytes.Add([Convert]::ToByte($bits.Substring($i, 8), 2))
    }
    $counter = [BitConverter]::GetBytes([long][Math]::Floor(([DateTimeOffset]::UtcNow.ToUnixTimeSeconds()) / $StepSeconds))
    [Array]::Reverse($counter)
    $hmac = [System.Security.Cryptography.HMACSHA1]::new([byte[]]$keyBytes.ToArray())
    $hash = $hmac.ComputeHash($counter)
    $offset = $hash[$hash.Length - 1] -band 0x0F
    $binary = ((([int]$hash[$offset] -band 0x7F) -shl 24) -bor ([int]$hash[$offset + 1] -shl 16) -bor ([int]$hash[$offset + 2] -shl 8) -bor [int]$hash[$offset + 3])
    return ($binary % 1000000).ToString('000000')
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

# Content assertions on rendered public/auth pages (not file-size only).
$domPages = @(
    @{ Name = 'landing content'; Url = "$BaseUrl/"; Contains = @('Grades you can verify. Changes you can trace.', 'Sealed grade ledger', 'Multi-person corrections') },
    @{ Name = 'login/auth content'; Url = "$BaseUrl/login"; Contains = @('Sign in to BAKAS', 'data-password-toggle', 'name="email"', 'Forgot your password?', 'Staff accounts require a one-time code') },
    @{ Name = 'public verify content'; Url = "$BaseUrl/slips/verify/0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef"; Contains = @('Grade slip verification', 'Invalid', 'never displays names, student numbers, or grades') }
)

foreach ($domPage in $domPages) {
    $prevPreference = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    $dom = & $ChromePath --headless=new --disable-gpu --user-data-dir=$profileDir --virtual-time-budget=8000 --dump-dom $domPage.Url 2>$null | Out-String
    $ErrorActionPreference = $prevPreference
    $missing = @()
    foreach ($needle in $domPage.Contains) {
        if (-not $dom.Contains($needle)) { $missing += $needle }
    }
    $detail = if ($missing.Count -eq 0) { "matched $($domPage.Contains.Count) marker(s)" } else { 'missing: ' + ($missing -join ' | ') }
    Report $domPage.Name ($missing.Count -eq 0) $detail
}

Remove-Item $profileDir -Recurse -Force -ErrorAction SilentlyContinue

# Optional authenticated dashboard + queue content assertions via agent-browser.
if (-not [string]::IsNullOrWhiteSpace($AuthEmail)) {
    $agentBrowser = Get-Command agent-browser -ErrorAction SilentlyContinue
    Report 'agent-browser available' ($null -ne $agentBrowser) 'needed for authenticated dashboard/queue checks'

    if ($null -ne $agentBrowser) {
        $session = 'bakas-smoke-' + [guid]::NewGuid().ToString('N').Substring(0, 8)
        $opened = Invoke-AgentBrowser $session @('open', "$BaseUrl/login")
        Report 'auth browser opened login' ($opened.Code -eq 0) ''

        $filled = Invoke-AgentBrowser $session @('find', 'label', 'Email address', 'fill', $AuthEmail)
        Report 'auth email filled' ($filled.Code -eq 0) ''

        $filled = Invoke-AgentBrowser $session @('find', 'label', 'Password', 'fill', $AuthPassword)
        Report 'auth password filled' ($filled.Code -eq 0) ''

        $submitted = Invoke-AgentBrowser $session @('find', 'role', 'button', 'click', '--name', 'Sign in')
        Report 'auth sign-in submitted' ($submitted.Code -eq 0) ''

        if (-not [string]::IsNullOrWhiteSpace($TotpSecret)) {
            $waited = Invoke-AgentBrowser $session @('wait', '--url', '**/two-factor-challenge')
            Report 'two-factor challenge reached' ($waited.Code -eq 0) ''

            $code = Get-TotpCode -Secret $TotpSecret
            $filled = Invoke-AgentBrowser $session @('find', 'label', 'Authentication code', 'fill', $code)
            Report 'totp code filled' ($filled.Code -eq 0) ''

            $verified = Invoke-AgentBrowser $session @('find', 'role', 'button', 'click', '--name', 'Verify')
            Report 'two-factor verify submitted' ($verified.Code -eq 0) ''
        }

        $waited = Invoke-AgentBrowser $session @('wait', '--url', '**/dashboard')
        Report 'authenticated dashboard reached' ($waited.Code -eq 0) ''

        $textResult = Invoke-AgentBrowser $session @('wait', '--text', $DashboardContains)
        $bodyResult = Invoke-AgentBrowser $session @('get', 'text', 'body')
        Report 'dashboard content' ($bodyResult.Code -eq 0 -and $bodyResult.Output.Contains($DashboardContains)) $DashboardContains

        $dashShot = Join-Path $OutDir 'dashboard-auth.png'
        $shotResult = Invoke-AgentBrowser $session @('screenshot', $dashShot)
        $dashOk = (Test-Path $dashShot) -and ((Get-Item $dashShot).Length -gt 5000)
        Report 'screenshot dashboard-auth' $dashOk "path=$dashShot"

        if (-not [string]::IsNullOrWhiteSpace($QueuePath)) {
            $queueUrl = $BaseUrl.TrimEnd('/') + '/' + $QueuePath.TrimStart('/')
            $openedQueue = Invoke-AgentBrowser $session @('open', $queueUrl)
            Report 'queue page opened' ($openedQueue.Code -eq 0) $QueuePath

            if (-not [string]::IsNullOrWhiteSpace($QueueContains)) {
                $queueWait = Invoke-AgentBrowser $session @('wait', '--text', $QueueContains)
                $queueBody = Invoke-AgentBrowser $session @('get', 'text', 'body')
                Report 'queue content' ($queueBody.Code -eq 0 -and $queueBody.Output.Contains($QueueContains)) $QueueContains
            }

            $queueShot = Join-Path $OutDir 'queue-auth.png'
            $queueShotResult = Invoke-AgentBrowser $session @('screenshot', $queueShot)
            $queueOk = (Test-Path $queueShot) -and ((Get-Item $queueShot).Length -gt 5000)
            Report 'screenshot queue-auth' $queueOk "path=$queueShot"
        }

        $closed = Invoke-AgentBrowser $session @('close')
    }
}

if ($failures -gt 0) {
    Write-Output "browser-smoke: $failures check(s) failed"
    exit 1
}
Write-Output 'browser-smoke: all checks passed'
exit 0
