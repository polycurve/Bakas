# BAKAS — Environment Baseline (Stage 0)

Date: 2026-12-23. Machine: local Windows development machine (Laragon).
All results below are actual command output from this machine unless marked BLOCKER/NOT TESTED.

## Verified runtime

| Item | Actual result |
|---|---|
| Laragon path | `C:\laragon` |
| Apache document root | `C:\laragon\www` |
| Apache | httpd 2.4.66 (VS18), running on port 80, `mod_php` with PHP 8.4.29 |
| PHP CLI (`where.exe php`) | `C:\laragon\bin\php\php-8.4.29-Win32-vs17-x64\php.exe` |
| PHP version | `PHP 8.4.29 (cli) (built: Dec 15 2026) (ZTS Visual C++ 2022 x64)` |
| PHP ini (CLI) | `C:\laragon\bin\php\php-8.4.29-Win32-vs17-x64\php.ini` |
| Thread Safety / Architecture / Compiler | enabled / x64 / Visual C++ 2022 (PHP API 20240924) |
| PHP under Apache | Verified separately via web request: `PHP=8.4.29 SAPI=apache2handler` |
| Composer | 2.11.4 |
| Node.js / npm | v24.13.0 / 11.14.1 |
| Git | 2.52.0.windows.1, user identity configured |
| Laravel (created skeleton) | Framework 13.49.0 (`php artisan --version`) |
| `composer audit` | No security vulnerability advisories found |
| `npm audit` (after `npm install`) | 0 vulnerabilities |
| Resolved frontend deps | tailwindcss 4.3.5, @tailwindcss/vite 4.3.5, laravel-vite-plugin 3.2.2, vite 8.4.6 (blueprint targeted vite 8.4.5; actual resolved patch differs), concurrently 10.1.0. Alpine.js not yet installed. |
| Skeleton smoke tests | `php artisan test` → 2 passed (default Laravel ExampleTests only; NOT SQL Server evidence) |

## SQL Server / PHP drivers

| Item | Status |
|---|---|
| PHP `sqlsrv` / `pdo_sqlsrv` before Stage 0 | NOT installed (`Extension 'sqlsrv' not present`, no DLLs in ext) |
| Action taken | Downloaded official Microsoft Drivers for PHP **5.14.0** (`Windows_5.14.0RTW.zip`, 4,053,494 bytes, SHA-256 `34183dc2d56a6d1d4059e2e150270801cab14fe51888bdce3162484ea56a0b9c` — matches GitHub release digest). Release notes confirm PHP 8.4 support (VS2022 build). |
| DLLs installed | `php_sqlsrv_84_ts_x64.dll`, `php_pdo_sqlsrv_84_ts_x64.dll` → PHP `ext\` |
| `php.ini` | Backed up to `php.ini.bak-before-sqlsrv-5.14`, then enabled both extensions |
| CLI verification | `php --ri sqlsrv` / `pdo_sqlsrv` → enabled, ExtensionVer 5.14.0+21120, no startup warnings |
| Apache verification | After Apache restart, web request: `sqlsrv=Y pdo_sqlsrv=Y`, PDO drivers `mysql,sqlite,sqlsrv` |
| ODBC Driver 18 | **BLOCKER — not installed.** Registry shows only the legacy built-in `SQL Server` driver. |
| SQL Server instance | **BLOCKER — not installed.** No MSSQL service, nothing listening on TCP 1433, no `sqlcmd`. |
| SQL Server connection test | **NOT TESTED.** No connection was attempted or claimed. Requires SQL Server + ODBC Driver 18 first. |

Note: the PHP extensions load and report enabled without ODBC Driver 18, but opening a connection will fail until ODBC Driver 18 and a SQL Server instance exist. The temporary SQLite file created by `composer create-project` was deleted; SQLite is not used as evidence for SQL Server behaviour.

## Project locations

- App: `C:\laragon\www\Bakas` (created Stage 0; Laragon URL `bakas.test` per vhost convention)
- References: `C:\laragon\BAKAS-References\Documents\` (handoff ZIP + extracted package + originals) — moved out of the app folder, outside the webroot, per implementation prompt §4.2. The previous placeholder repo (initial commit) was preserved there intact.
