# ARU Lost & Found System — Setup Guide

## Quick Start (XAMPP / Local)

### 1. Copy project
Place the `lost-found-aru/` folder inside your XAMPP `htdocs/`:
```
C:\xampp\htdocs\lost-found-aru\      (Windows)
/opt/lampp/htdocs/lost-found-aru/    (Linux)
```

### 2. Create the database
Open phpMyAdmin → New → Name it `aru_lost_found` → Go
Then click **Import** → choose `database/schema.sql` → Execute.

### 3. Configure the app
Edit `config/app.php`:
```php
define('APP_URL', 'http://localhost/lost-found-aru');
```

Edit `config/db.php` if your MySQL credentials differ:
```php
define('DB_USER', 'root');
define('DB_PASS', '');
```

### 4. Install PHPMailer
If you have Composer:
```bash
composer require phpmailer/phpmailer
```
Or download and place the PHPMailer files in `vendor/phpmailer/`.

### 5. Configure SMTP (for email notifications)
Edit `config/app.php`:
```php
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_USER', 'your_email@gmail.com');
define('SMTP_PASS', 'your_app_password');
```
For Gmail: use an App Password (not your main password).

### 6. Open in browser
```
http://localhost/lost-found-aru/
```

### 7. Default admin login
```
Email:    admin@aru.ac.tz
Password: Admin@ARU2025
```
**Change this immediately after first login!**

---

## File Structure Summary

| Folder/File         | Purpose                              |
|---------------------|--------------------------------------|
| `config/`           | DB connection + app constants        |
| `includes/`         | Shared helpers, auth, mailer, layout |
| `auth/`             | Login, register, logout, reset       |
| `pages/`            | Student/staff-facing pages           |
| `admin/`            | Admin-only panel                     |
| `security/`         | Security officer panel               |
| `api/`              | JSON stats, cron archive script      |
| `assets/`           | CSS, JS, images                      |
| `uploads/`          | User-uploaded item/claim photos      |
| `database/`         | SQL schema file                      |
| `tests/`            | Functional test script               |

---

## Cron Job (auto-archive stale items)
Add to crontab (`crontab -e`):
```
0 2 * * * php /var/www/html/lost-found-aru/api/archive_stale.php
```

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
| `/pages/item_detail.php?id=X`    | Everyone                |
| `/auth/login.php`                | Guests                  |
| `/auth/register.php`             | Guests                  |
| `/auth/forgot_password.php`      | Guests                  |
| `/pages/report.php`              | Logged-in users         |
| `/pages/my_reports.php`          | Logged-in users         |
| `/pages/edit_report.php?id=X`    | Owner or Admin          |
| `/pages/notifications.php`       | Logged-in users         |
| `/admin/dashboard.php`           | Admin only              |
| `/admin/users.php`               | Admin only              |
| `/admin/export.php?type=open`    | Admin only              |
| `/security/dashboard.php`        | Security + Admin        |
| `/api/stats.php`                 | Public (JSON)           |
