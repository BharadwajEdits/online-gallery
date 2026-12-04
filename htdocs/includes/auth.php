<?php
/**
 * ONLINE GALLERY - Authentication, Session Security, Rate Limiting & Audit Logs
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

if (!defined('OG_ROOT')) {
    exit('Direct access denied.');
}

/**
 * Records an activity log entry.
 */
function og_log_activity(string $eventType, string $actor = 'system', ?string $targetType = null, ?string $targetId = null, array $details = []): void
{
    if (!og_is_installed()) {
        return;
    }
    try {
        $stmt = og_db()->prepare(
            'INSERT INTO activity_logs (event_type, actor, ip_address, target_type, target_id, details_json)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            substr($eventType, 0, 60),
            substr($actor, 0, 80),
            og_client_ip(),
            $targetType !== null ? substr($targetType, 0, 40) : null,
            $targetId !== null ? substr($targetId, 0, 64) : null,
            !empty($details) ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
        ]);
    } catch (Throwable $e) {
        // Do not break application flow if logging fails
    }
}

/**
 * Checks whether the current session is an authenticated administrator.
 * Enforces idle timeout and periodic session ID rotation.
 */
function og_is_authenticated(): bool
{
    if (!og_is_installed()) {
        return false;
    }

    og_start_session();
    if (empty($_SESSION['og_admin_id']) || empty($_SESSION['og_auth_sig'])) {
        return false;
    }

    $expectedSig = hash_hmac('sha256', (string) $_SESSION['og_admin_id'] . '|' . (string) ($_SESSION['og_admin_user'] ?? ''), OG_APP_SECRET);
    if (!hash_equals($expectedSig, (string) $_SESSION['og_auth_sig'])) {
        og_logout_session();
        return false;
    }

    $settings = og_get_settings();
    $timeoutMinutes = max(10, min(1440, (int) ($settings['session_timeout_minutes'] ?? 120)));
    $lastActive = (int) ($_SESSION['og_last_active'] ?? 0);
    if ($lastActive > 0 && (time() - $lastActive) > ($timeoutMinutes * 60)) {
        og_logout_session();
        return false;
    }

    $_SESSION['og_last_active'] = time();

    if (empty($_SESSION['og_regenerated_at']) || (time() - (int) $_SESSION['og_regenerated_at']) > 900) {
        session_regenerate_id(true);
        $_SESSION['og_regenerated_at'] = time();
    }

    return true;
}

/**
 * Requires an authenticated admin for API endpoints.
 */
function og_require_admin_api(): array
{
    if (!og_is_installed()) {
        og_json(['ok' => false, 'error' => 'Application not installed.'], 503);
    }
    if (!og_is_authenticated()) {
        og_json(['ok' => false, 'error' => 'Authentication required.'], 401);
    }
    return [
        'id' => (int) $_SESSION['og_admin_id'],
        'username' => (string) $_SESSION['og_admin_user'],
    ];
}

/**
 * Checks login rate limit: max 5 failed attempts in 15 minutes per IP.
 */
function og_check_login_rate_limit(string $ip): array
{
    $pdo = og_db();
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS fail_count, MAX(attempted_at) AS last_attempt
         FROM login_attempts
         WHERE ip_address = ? AND success = 0 AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)'
    );
    $stmt->execute([$ip]);
    $row = $stmt->fetch();
    $count = (int) ($row['fail_count'] ?? 0);
    if ($count >= 5) {
        return ['allowed' => false, 'remaining_minutes' => 15, 'attempts' => $count];
    }
    return ['allowed' => true, 'remaining_minutes' => 0, 'attempts' => $count];
}

/**
 * Attempts administrator login with rate limiting and session regeneration.
 */
function og_attempt_login(string $username, string $password): array
{
    $ip = og_client_ip();
    $limit = og_check_login_rate_limit($ip);
    if (!$limit['allowed']) {
        return [
            'ok' => false,
            'error' => 'Too many failed login attempts. Please wait 15 minutes before trying again.',
            'rate_limited' => true,
        ];
    }

    $pdo = og_db();
    $stmt = $pdo->prepare('SELECT id, username, password_hash, role FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    $valid = $user && password_verify($password, (string) $user['password_hash']);

    $logAttempt = $pdo->prepare('INSERT INTO login_attempts (ip_address, username, success) VALUES (?, ?, ?)');
    $logAttempt->execute([$ip, substr($username, 0, 80), $valid ? 1 : 0]);

    if (!$valid) {
        og_log_activity('login_failed', $username ?: 'unknown', 'auth', null, ['ip' => $ip]);
        return ['ok' => false, 'error' => 'Invalid username or password.'];
    }

    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $upd->execute([$newHash, $user['id']]);
    }

    $updLogin = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
    $updLogin->execute([$user['id']]);

    og_start_session();
    session_regenerate_id(true);
    $_SESSION['og_admin_id'] = (int) $user['id'];
    $_SESSION['og_admin_user'] = (string) $user['username'];
    $_SESSION['og_auth_sig'] = hash_hmac('sha256', (string) $user['id'] . '|' . (string) $user['username'], OG_APP_SECRET);
    $_SESSION['og_last_active'] = time();
    $_SESSION['og_regenerated_at'] = time();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    og_log_activity('login_success', (string) $user['username'], 'auth', (string) $user['id']);

    return [
        'ok' => true,
        'user' => [
            'id' => (int) $user['id'],
            'username' => (string) $user['username'],
            'role' => (string) $user['role'],
        ],
    ];
}

/**
 * Destroys admin session cleanly.
 */
function og_logout_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        og_start_session();
    }
    $actor = $_SESSION['og_admin_user'] ?? 'admin';
    if (!empty($_SESSION['og_admin_id'])) {
        og_log_activity('logout', (string) $actor, 'auth', (string) $_SESSION['og_admin_id']);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}
