# CareerHub — Modern Secure PHP 8.3 Career Portal

Rebuilt from legacy PHP 5 `mysql_connect()` scripts into a **secure, zero-config PHP 8.3 job portal** using **PDO prepared statements**, **bcrypt password hashing**, **CSRF tokens**, and **SQLite** (with optional MySQL DSN env var).

## Security & Architecture Upgrades
- Replaced removed PHP 5 `mysql_connect()` with **PDO (`sqlite` default, `CAREERHUB_DSN` for MySQL/Postgres)**.
- Added **`password_hash()` / `password_verify()`** authentication + `session_regenerate_id(true)`.
- Added **CSRF tokens** on every POST mutation and **`htmlspecialchars()`** output escaping.
- Role-based dashboards: **Job Seekers** (filter, apply, track status) & **Employers** (post roles, update applicant pipeline).
- Pre-seeded realistic demo jobs & accounts out of the box.
- Automated **PHP 8.3 syntax lint + smoke test CI** via GitHub Actions.

## Quickstart

```bash
php -S 127.0.0.1:8000 -t public
```

Open `http://127.0.0.1:8000`.

### Demo Accounts
- **Seeker:** `seeker@careerhub.local` / `DemoSeeker!2026`
- **Employer:** `employer@careerhub.local` / `DemoEmployer!2026`

## Tests

```bash
php tests/smoke.php
```
## Deployment

- **Render (Docker, free tier):** [Deploy to Render](https://render.com/deploy?repo=https://github.com/AbhishekPatel9305/Online-Career-Portal-master)
- **Local Docker:**

```bash
docker build -t careerhub-php .
docker run --rm -p 8080:8080 careerhub-php
```
