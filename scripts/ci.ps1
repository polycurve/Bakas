<#
.SYNOPSIS
    BAKAS local CI gate: formatting, tests, audit, test-DB restore, browser smoke.

.DESCRIPTION
    Mirrors what a CI pipeline should run for this repo on a Windows/Laragon
    machine (or any host with PHP 8.4 + SQL Server + Chrome):
      1. Pint in test mode (fails on style issues, changes nothing)
      2. npm run build (production Vite assets for the test suite)
      3. Full PHPUnit suite (SQL Server bakas_test)
      4. composer audit + npm audit
      5. Restore bakas_test (migrate + provisioning 02 + grant gate 03)
      6. Browser smoke (scripts/browser-smoke.ps1) unless -SkipBrowserSmoke

    sqlcmd is discovered via SQLCMD_PATH, PATH, or the ODBC Client SDK
    folders; when it cannot be found or configured, the restore step fails
    (it is never skipped as success).

    Every step runs even when an earlier one fails; the script exits 1 if any
    step failed, 0 otherwise. Do NOT call `exit` inside a Step block — that
    would terminate the whole script. Use `$script:stepFailed = $true` and
    `return` instead.

.PARAMETER SkipBrowserSmoke
    Skip the headless-Chrome browser smoke step (e.g. no Chrome on the agent).

.PARAMETER BaseUrl
    Base URL for the browser smoke step. Default: http://bakas.test
#>
param(
    [switch]$SkipBrowserSmoke,
    [string]$BaseUrl = 'http://bakas.test'
)

$ErrorActionPreference = 'Continue'
Set-Location (Join-Path $PSScriptRoot '..')
$failures = @()

function Resolve-Sqlcmd {
    if (-not [string]::IsNullOrWhiteSpace($env:SQLCMD_PATH)) {
        if (Test-Path $env:SQLCMD_PATH) { return $env:SQLCMD_PATH }
        return $null
    }
    $command = Get-Command sqlcmd -ErrorAction SilentlyContinue
    if ($null -ne $command) { return $command.Source }
    $candidates = Get-ChildItem 'C:\Program Files\Microsoft SQL Server\Client SDK\ODBC\*\Tools\Binn\SQLCMD.EXE' -ErrorAction SilentlyContinue |
        Sort-Object FullName -Descending
    if ($candidates) { return $candidates[0].FullName }
    return $null
}

function Step([string]$Name, [scriptblock]$Body) {
    Write-Output "`n=== $Name ==="
    $script:stepFailed = $false
    $global:LASTEXITCODE = 0
    & $Body
    if ($script:stepFailed -or $LASTEXITCODE -ne 0) {
        $script:failures += $Name
        Write-Output "--- FAILED: $Name"
    } else {
        Write-Output "--- OK: $Name"
    }
}

# 1. Pint (test mode: report only, CI must fail on style drift)
Step 'Pint (test mode)' {
    php vendor/bin/pint --test --format agent
}

# 2. Frontend build (tests assert built Vite assets are present)
Step 'npm run build' {
    npm run build
}

# 3. Full test suite (SQL Server bakas_test via .env.testing / phpunit.xml)
Step 'PHPUnit full suite' {
    php artisan test --compact
}

# 4. Security audits
Step 'composer audit' {
    composer audit --no-interaction
}

Step 'npm audit' {
    npm audit
}

# 5. Restore the test database (test runs roll migrations back)
Step 'Restore bakas_test (migrate + provisioning + gate)' {
    $sqlcmd = Resolve-Sqlcmd
    if ([string]::IsNullOrWhiteSpace($sqlcmd)) {
        Write-Output 'sqlcmd not found: set SQLCMD_PATH or add sqlcmd to PATH (restore cannot be skipped)'
        $script:stepFailed = $true
        return
    }
    $env:DB_DATABASE = 'bakas_test'
    php artisan migrate --env=migration --force
    Remove-Item Env:\DB_DATABASE -ErrorAction SilentlyContinue
    if ($LASTEXITCODE -ne 0) { $script:stepFailed = $true; return }

    & $sqlcmd -S localhost -E -N -C -d bakas_test -b -i database\provisioning\02_configure_database.sql
    if ($LASTEXITCODE -ne 0) { $script:stepFailed = $true; return }

    & $sqlcmd -S localhost -E -N -C -d bakas_test -b -i database\provisioning\03_grant_application_execute.sql
    if ($LASTEXITCODE -ne 0) { $script:stepFailed = $true; return }
}

# 5. Browser smoke (headless Chrome screenshots + health)
if (-not $SkipBrowserSmoke) {
    Step 'Browser smoke' {
        powershell -NoProfile -ExecutionPolicy Bypass -File scripts\browser-smoke.ps1 -BaseUrl $BaseUrl
    }
} else {
    Write-Output "`nBrowser smoke skipped (-SkipBrowserSmoke)"
}

Write-Output "`n=== CI summary ==="
if ($failures.Count -gt 0) {
    Write-Output ("FAILED steps: " + ($failures -join ', '))
    exit 1
}
Write-Output 'All CI steps passed.'
exit 0
