# ARU Lost & Found System — Setup Guide

## Quick Start (XAMPP / Local)

### 1. Copy project
Place the `lost-found-aru/` folder inside your XAMPP `htdocs/`:
```
C:\xampp\htdocs\lost-found-aru\      (Windows)
/opt/lampp/htdocs/lost-found-aru/    (Linux)
```

### 2. Install the database (schema + main accounts)
Make sure MySQL is running, then run the CLI installer. It creates the DB,
tables, seed categories/locations, **and** the admin + security accounts with
the passwords *you* provide (via `ADMIN_PASSWORD` / `SECURITY_PASSWORD` env,
or an interactive prompt):
```bash
php database/install.php
```

> ⚠️ No credentials ship in the repository. `schema.sql` defines the schema and
> seed data only — it does **not** hardcode any account hashes. If you prefer
> `phpMyAdmin`, import `database/schema.sql` for the schema, then still run
> `php database/install.php` to create the accounts.

### 3. Keep an existing database up to date (migrations)
For a database that already exists, apply forward-only schema changes with:
```bash
php database/migrate.php              # apply pending migrations
php database/migrate.php --list       # show which are pending/applied
```
Applied migrations are recorded in a `schema_migrations` table and never
re-run (see `database/migrations/`). Fresh installs via the installer already
include everything, so migration/install only applies to pre-existing DBs.

### 3. Configure the app (environment variables)
Copy the example environment file and edit it:
```bash
cp .env.example .env        # Windows: copy .env.example .env
```
Supported variables (see `.env.example` for the full list):

| Variable      | Purpose                          | Default                        |
|---------------|----------------------------------|--------------------------------|
| `APP_URL`     | Public base URL (no trailing /)  | `http://localhost/lost-found-aru` |
| `APP_ENV`     | `local` shows errors             | `production`                   |
| `DB_HOST/PORT/NAME/USER/PASS` | MySQL connection      | `localhost / 3306 / aru_lost_found / root / (empty)` |
| `SMTP_HOST`   | SMTP server                      | *(blank = email disabled)*     |
| `SMTP_PORT`   | SMTP port                        | `587`                          |
| `SMTP_USER`   | SMTP username                    | *(blank)*                      |
| `SMTP_PASS`   | SMTP password / app password     | *(blank)*                      |
| `SMTP_SECURE` | `tls`, `ssl`, or empty           | `tls`                          |

**No dotenv library needed** — the app ships a tiny zero-dependency `.env` loader
(`config/app.php`). Real environment variables (Apache `SetEnv`, systemd
`Environment=`, shell exports) **always take priority** over the `.env` file, so you
can deploy to a server without `.env` by exporting the same variables there.

> 🔒 `.env` is gitignored — never commit real SMTP credentials.

### 4. SMTP (email notifications)
Edit `.env`:
```ini
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USER=you@gmail.com
SMTP_PASS=your_16_char_app_password
SMTP_SECURE=tls
```
For Gmail use an **App Password** (not your main password). When SMTP is left blank
the app still works — in-app notifications are created and emails are logged to
`storage/logs/mail.log` instead of being sent.

### 5. Upload limits
Uploads are capped at **5 MB** in three places that must stay in sync:
`config/app.php` (`MAX_UPLOAD_BYTES`), the root `.htaccess`
(`upload_max_filesize 5M` / `post_max_size 6M`), and the client-side JS checks.
If you also set these in `php.ini`, keep them identical.

### 6. Open in browser
```
http://localhost/lost-found-aru/
```

### 7. Log in with the accounts you created
`database/install.php` prints the admin and security account emails (defaults:
`admin@aru.ac.tz`, `security@aru.ac.tz`) and stores their password hashes. Your
chosen passwords are never printed back — keep them safe. Students register
their own accounts with their `@aru.ac.tz` email.

---

## Bootstrapping & error handling

Every page, API endpoint and CLI worker starts with a single line:

```php
require_once __DIR__ . '/../includes/bootstrap.php';
```

It loads config → helpers → session/auth, and installs the global error
handler: every uncaught exception/fatal is **logged** to
`storage/logs/app.log` and **never hidden** — CLI scripts print to STDERR
and exit non-zero; web requests get a clean HTTP 500 page (with full
details only when `APP_ENV=local`). Errors are never redirected to the
homepage or swallowed behind a flash message.

Unknown URLs get a clean 404 page instead of a bare server error:

- **Apache**: `ErrorDocument 404 /404.php` (root `.htaccess`; adjust the
  path for subdirectory installs).
- **Built-in dev server**: start it with the router so unknown paths and
  secret dotfiles (`/.env`, `/.git/*`) render/deny correctly:
  ```bash
  php -S 127.0.0.1:8090 -t . router.php
  ```
- **In-app**: `pages/item_detail.php` / `pages/edit_report.php` render the
  same page via `aru_404()` when the requested item doesn't exist.

The `.htaccess` also denies direct web access to `.env` (it contains SMTP
credentials), matching the dev-server router's behaviour.

## Security notes (implemented)

- **Sessions**: `HttpOnly`, `SameSite=Lax`, `Secure` when served over HTTPS,
  session id regenerated on login (`includes/auth.php`).
- **Registration is restricted to `@aru.ac.tz`** addresses (server-side +
  client-side validation).
- **CSRF tokens** on every state-changing form (`csrf_field()` / `verify_csrf()`).
- **Prepared statements** throughout (PDO).
- **Uploads**: extension + MIME validation, random filenames, PHP execution
  disabled inside `uploads/` (see `uploads/.htaccess`).
- Notifications are **not** auto-marked-read on page load; users mark them read
  explicitly (`pages/notifications.php`).

---

## File Structure Summary

| Folder/File         | Purpose                              |
|---------------------|--------------------------------------|
| `config/`           | Env loader + app/DB/SMTP constants   |
| `includes/bootstrap.php` | Single bootstrap: config + helpers + session + global error handler |
| `includes/`         | Shared helpers, auth, mailer, layout |
| `auth/`             | Login, register, logout              |
| `pages/`            | Student/staff-facing pages           |
| `admin/`            | Admin panel (claim approvals)        |
| `security/`         | Security officer panel               |
| `index.php`         | Public homepage                      |
| `assets/`           | CSS/JS placeholder images            |
| `uploads/`          | User-uploaded item/claim photos      |
| `database/`         | SQL schema + seed data               |
| `tests/`            | Functional test script               |
| `storage/logs/`     | Runtime logs (gitignored)            |

## Run Tests (CLI)
```bash
php tests/functional_test.php
```

---

## Pages Reference

| URL                              | Who can access          |
|----------------------------------|-------------------------|
| `/index.php`                     | Everyone                |
| `/pages/browse.php`              | Everyone                |
| `/pages/item_detail.php?id=X`    | Everyone (claims need login) |
| `/auth/login.php`                | Guests                  |
| `/auth/register.php`             | Guests (`@aru.ac.tz` only) |
| `/auth/logout.php`               | Logged-in users         |
| `/pages/report.php`              | Logged-in users         |
| `/pages/report_lost.php`         | Logged-in users         |
| `/pages/report_found.php`        | Logged-in users         |
| `/pages/my_reports.php`          | Logged-in users         |
| `/pages/edit_report.php?id=X`    | Owner or Admin          |
| `/pages/notifications.php`       | Logged-in users         |
| `/pages/notification_settings.php` | Logged-in users       |
| `/admin/dashboard.php`           | Admin only              |
| `/security/dashboard.php`        | Security + Admin        |
