<?php
// ============================================================
// includes/auth.php — Sessions & authentication
//
// Session hardening (as required):
//   - HttpOnly cookie
//   - SameSite=Lax
//   - Secure flag automatically when served over HTTPS
//   - Regenerate the session id on login
// ============================================================

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');

    session_set_cookie_params([
        'lifetime' => 0,          // session cookie
        'path'     => '/',
        'domain'   => '',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('ARUSESSID');
    session_start();
}

// ── Guards ──────────────────────────────────────────────────
function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

/**
 * Fresh copy of the logged-in user, or null.
 *
 * The user is re-read from the database on every request (static only
 * caches within the current request), so account changes — deactivation
 * (is_active) and role changes — take effect immediately: an inactive or
 * deleted account is treated as logged out and the session is cleared,
 * and $_SESSION['user_role'] is kept in sync with the DB.
 */
function current_user(): ?array
{
    if (!is_logged_in()) {
        return null;
    }
    static $user = false;
    if ($user === false) {
        $stmt = db()->prepare('SELECT * FROM users WHERE id=?');
        $stmt->execute([(int)$_SESSION['user_id']]);
        $row = $stmt->fetch();
        if (!$row || (int)$row['is_active'] !== 1) {
            logout_user();
            $user = null;
        } else {
            $_SESSION['user_role'] = $row['role'];
            $user = $row;
        }
    }
    return $user;
}

function require_login(): void
{
    if (is_logged_in()) {
        // Session may exist but the account may have been deactivated or
        // deleted since the session was created — validate against the DB.
        if (current_user() !== null) {
            return;
        }
        logout_user();
    }
    $redirect = $_SERVER['REQUEST_URI'] ?? '';
    $query    = $redirect ? '?redirect=' . urlencode($redirect) : '';
    header('Location: ' . APP_URL . '/auth/login.php' . $query);
    exit;
}

/**
 * require_role('admin')      → only admins
 * require_role('security')   → security staff OR admins
 */
function require_role(string $role): void
{
    require_login();
    $user = current_user();
    if (!$user) {
        require_login();
    }
    $allowed = ($role === 'security')
        ? in_array($user['role'], ['security', 'admin'], true)
        : ($user['role'] === $role);
    if (!$allowed) {
        http_response_code(403);
        exit('Access denied.');
    }
}

// ── Login / logout ──────────────────────────────────────────
function login_user(string $email, string $password): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE email=?');
    $stmt->execute([strtolower(trim($email))]);
    $user = $stmt->fetch();

    if (!$user || !verify_password($password, $user['password'])) {
        return null;
    }

    // Deactivated accounts cannot sign in. Return null so the caller
    // shows the generic error (avoids account enumeration).
    if ((int)$user['is_active'] !== 1) {
        return null;
    }

    session_regenerate_id(true);
    $_SESSION['user_id']   = (int)$user['id'];
    $_SESSION['user_role'] = $user['role'];
    return $user;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Where a freshly logged-in user should land, by role.
 */
function home_for_role(string $role): string
{
    return match ($role) {
        'admin'    => '/admin/dashboard.php',
        'security' => '/security/dashboard.php',
        default    => '/pages/dashboard.php',
    };
}
