# BAKAS — Environment Baseline (Stage 0)

Date: 2026-12-23. Machine: local Windows development machine (Laragon).
SQL Server / ODBC items below re-verified 2026-12-24 (see the SQL Server / PHP drivers table).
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
| Local web host | Laragon vhost `bakas.test` → DocumentRoot `C:/laragon/www/Bakas/public`; `curl http://bakas.test/` → HTTP 200; `curl http://bakas.test/health` → `{"status":"ok","app":"BAKAS","database":"ok","time_utc":"..."}` (verified 2026-12-24). vhost file `C:\laragon\etc\apache2\sites-enabled\bakas.conf` plus hosts entry `127.0.0.1 bakas.test` — outside the repo, not versioned. |
| Test database | SQL Server database `bakas_test` created via `sqlcmd`; `phpunit.xml` uses sqlsrv with `DB_CONNECTION=sqlsrv`, `DB_HOST=127.0.0.1`, `DB_PORT=1433`, `DB_DATABASE=bakas_test`; skeleton SQLite `:memory:` lines removed (verified 2026-12-24). Credentials/trust inherited from local gitignored `.env`. |

## SQL Server / PHP drivers

| Item | Status |
|---|---|
| PHP `sqlsrv` / `pdo_sqlsrv` before Stage 0 | NOT installed (`Extension 'sqlsrv' not present`, no DLLs in ext) |
| Action taken | Downloaded official Microsoft Drivers for PHP **5.14.0** (`Windows_5.14.0RTW.zip`, 4,053,494 bytes, SHA-256 `34183dc2d56a6d1d4059e2e150270801cab14fe51888bdce3162484ea56a0b9c` — matches GitHub release digest). Release notes confirm PHP 8.4 support (VS2022 build). |
| DLLs installed | `php_sqlsrv_84_ts_x64.dll`, `php_pdo_sqlsrv_84_ts_x64.dll` → PHP `ext\` |
| `php.ini` | Backed up to `php.ini.bak-before-sqlsrv-5.14`, then enabled both extensions |
| CLI verification | `php --ri sqlsrv` / `pdo_sqlsrv` → enabled, ExtensionVer 5.14.0+21120, no startup warnings |
| Apache verification | After Apache restart, web request: `sqlsrv=Y pdo_sqlsrv=Y`, PDO drivers `mysql,sqlite,sqlsrv` |
| ODBC Driver 18 (verified 2026-12-24) | **Installed.** Microsoft ODBC Driver 18 for SQL Server **18.7.1.1** installed via winget; the registry now lists `ODBC Driver 18 for SQL Server`. (Previously BLOCKER — only the legacy built-in `SQL Server` driver was present.) |
| SQL Server instance (verified 2026-12-24) | **Installed and running.** SQL Server **2025 Developer** (`Microsoft.SQLServer.2025.Developer` 17.0.1000.7) via winget - "Successfully installed", service `MSSQLSERVER` Running. The SQL Server 2022 SSEI bootstrapper is retired — it failed with "This version of the installer is no longer supported. Please download again from the download site." (FatalActivityException) — so 2025 Developer was used instead; the blueprint does not pin a SQL Server version. Configured: Mixed Mode (`LoginMode=2`), TCP/IP enabled, port **1433** listening, `sa` enabled with the password taken from the local gitignored `.env` (value never printed or recorded). |
| SQL Server connection test (verified 2026-12-24) | **PASSED.** PHP `sqlsrv` temp script (since deleted): connected to `master`, created database **`bakas`**, reconnected to `bakas`; `SELECT @@VERSION` -> `Microsoft SQL Server 2025 (RTM) - 17.0.1000.7 (X64)`; INFORMATION_SCHEMA user tables = 0. Laravel: `php artisan db:show` exit 0 -> SQL Server `17.00.1000`, Connection `sqlsrv`, Database `bakas`, Host `127.0.0.1`, Port `1433`, Username `sa`, Open Connections 1, Tables 0. **No migrations have been run.** |

Certificate note (2026-12-24): ODBC Driver 18 encrypts by default and rejects SQL Server's self-signed certificate. Local-development exception recorded: the local gitignored `.env` sets `DB_TRUST_SERVER_CERTIFICATE=true`. The committed configuration default remains `'trust_server_certificate' => false` with `'encrypt' => 'yes'` (`config/database.php` env lines uncommented; Pint passed). **Production must use a trusted certificate** — the trust flag is a local-development-only exception.

The temporary SQLite file created by `composer create-project` was deleted; SQLite is not used as evidence for SQL Server behaviour.

## Project locations

- App: `C:\laragon\www\Bakas` (created Stage 0; Laragon URL `bakas.test` per vhost convention)
- References: `C:\laragon\BAKAS-References\Documents\` (handoff ZIP + extracted package + originals) — moved out of the app folder, outside the webroot, per implementation prompt §4.2. The previous placeholder repo (initial commit) was preserved there intact.
