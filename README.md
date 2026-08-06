# ARU Lost & Found System — Setup Guide

## Quick Start (XAMPP / Local)

### 1. Copy project
Place the `lost-found-aru/` folder inside your XAMPP `htdocs/`:
```
C:\xampp\htdocs\lost-found-aru\      (Windows)
/opt/lampp/htdocs/lost-found-aru/    (Linux)
```

### 2. Create the database
Make sure MySQL is running, then import the schema (creates the DB, tables **and seed data**):
```bash
mysql -u root < database/schema.sql        # XAMPP default: no password
# or via phpMyAdmin → Import → database/schema.sql
```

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

### 5. Telegram bot (server-side alerts)
The app can push claim/match alerts to users' Telegram via a bot. Setup:

1. In Telegram, message **@BotFather** → `/newbot` and copy the token.
2. Paste it in **Admin → Settings → Telegram Bot** and click *Save Token*.
3. Click *Register Webhook* (the site must be reachable over HTTPS from Telegram).
4. Each user then links their account from **Notification Settings → Link Telegram**:
   they generate a pairing code and send `/start <CODE>` to the bot.

The token can also be set via `.env` (`TELEGRAM_BOT_TOKEN`) as a fallback.
`TELEGRAM_API_BASE` exists so tests can point at a mock server.

### 6. Upload limits
Uploads are capped at **5 MB** in three places that must stay in sync:
`config/app.php` (`MAX_UPLOAD_BYTES`), the root `.htaccess`
(`upload_max_filesize 5M` / `post_max_size 6M`), and the client-side JS checks.
If you also set these in `php.ini`, keep them identical.

### 7. Open in browser
```
http://localhost/lost-found-aru/
```

### 8. Default accounts (seeded)
| Role     | Email               | Password      | Lands on          |
|----------|---------------------|---------------|-------------------|
| Admin    | `admin@aru.ac.tz`   | `Admin@ARU2025` | `/admin/dashboard.php` |
| Security | `security@aru.ac.tz`| `Sec@ARU2025`  | `/security/dashboard.php` |

**Change these immediately after first login!** Students register their own
accounts with their `@aru.ac.tz` email.

---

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

## Search Functionality

The search feature allows users to find lost and found items by searching across multiple fields:
- **Title**: Item titles (highest relevance)
- **Description**: Detailed item descriptions
- **Category**: Item category names
- **Location**: Location names where items were found/lost

Search results are sorted by relevance, with items matching the search term in the title appearing first, followed by category and location matches, and finally description matches. Within each relevance tier, results are sorted by most recent first.

The search uses SQL LIKE queries with wildcard matching, providing a balance between simplicity and effectiveness for a campus environment.

---

## File Structure Summary

| Folder/File         | Purpose                              |
|---------------------|--------------------------------------|
| `config/`           | Env loader + app/DB/SMTP constants   |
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
