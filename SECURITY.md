# Security Policy

## Project status

BAKAS is an institutional prototype for tamper-evident grade management and verification.
It runs on synthetic data only and has not been certified by a school, government body, or
privacy regulator. Security controls are exercised by the automated test suite and local
provisioning/boundary evidence; they are not a claim of formal certification.

## Supported versions

Only the current `main` branch (latest commit) receives security fixes. Older local
checkpoints and feature branches are not maintained.

## Reporting a vulnerability

Please report security issues privately; do not open a public issue with exploit details
or real student data.

- Preferred: use GitHub's private vulnerability reporting (**Security → Report a
  vulnerability**) on the `polycurve/Bakas` repository.
- Include the affected version/commit, reproduction steps, impact, and any suggested fix.
- This is a volunteer prototype maintained on a best-effort basis; no formal response SLA
  is promised.

Please do not include real passwords, TOTP secrets, recovery codes, signing/HMAC keys, or
personal education records in a report. Use synthetic examples and redact secrets.

## Scope highlights

Reports about the following are especially useful:

- authentication/session/MFA/passkey step-up or authorization boundaries;
- grade/ledger integrity (submission, correction workflow, slip issuance/verification);
- stored SQL injection, XSS, CSRF, file-upload and disclosure issues;
- secret handling in provisioning, CI, logs, and `.env.example`.

## Local development safety

- Never commit `.env*` secrets, ledger/slip keys, or password values.
- Run tests only against the disposable SQL Server database `bakas_test`.
- Provisioning scripts read passwords from environment variables or secret stores, never
  from committed files or command-line arguments.
