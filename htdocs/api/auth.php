<?php
/**
 * ONLINE GALLERY - Authentication & Session API
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

define('OG_ROOT', dirname(__DIR__));
require_once OG_ROOT . '/includes/bootstrap.php';
require_once OG_ROOT . '/includes/auth.php';

og_send_security_headers(true);

$action = $_GET['action'] ?? ($_POST['action'] ?? 'session');

if ($action === 'session') {
    $installed = og_is_installed();
    $authed = $installed ? og_is_authenticated() : false;
    og_json([
        'ok' => true,
        'installed' => $installed,
        'authenticated' => $authed,
        'user' => $authed ? [
            'id' => (int) $_SESSION['og_admin_id'],
            'username' => (string) $_SESSION['og_admin_user'],
        ] : null,
        'branding' => og_get_branding(),
        'csrf_token' => og_csrf_token(),
    ]);
}

if (!og_is_installed()) {
    og_json(['ok' => false, 'error' => 'Gallery is not installed yet.'], 503);
}

if ($action === 'login') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        og_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
    }
    $input = og_json_input();
    og_require_csrf($input);

    $username = trim((string) ($input['username'] ?? ''));
    $password = (string) ($input['password'] ?? '');
    if ($username === '' || $password === '') {
        og_json(['ok' => false, 'error' => 'Username and password are required.'], 422);
    }

    $res = og_attempt_login($username, $password);
    if (!$res['ok']) {
        $status = !empty($res['rate_limited']) ? 429 : 401;
        og_json($res, $status);
    }

    og_json([
        'ok' => true,
        'user' => $res['user'],
        'csrf_token' => og_csrf_token(),
        'branding' => og_get_branding(),
    ]);
}

if ($action === 'logout') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        og_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
    }
    $input = og_json_input();
    og_require_csrf($input);
    og_logout_session();
    og_json(['ok' => true]);
}

if ($action === 'change_password') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        og_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
    }
    $admin = og_require_admin_api();
    $input = og_json_input();
    og_require_csrf($input);

    $current = (string) ($input['current_password'] ?? '');
    $newPass = (string) ($input['new_password'] ?? '');
    $confirm = (string) ($input['confirm_password'] ?? '');

    if (strlen($newPass) < 8) {
        og_json(['ok' => false, 'error' => 'New password must be at least 8 characters.'], 422);
    }
    if ($newPass !== $confirm) {
        og_json(['ok' => false, 'error' => 'New passwords do not match.'], 422);
    }

    $pdo = og_db();
    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$admin['id']]);
    $row = $stmt->fetch();
    if (!$row || !password_verify($current, (string) $row['password_hash'])) {
        og_json(['ok' => false, 'error' => 'Current password is incorrect.'], 403);
    }

    $newHash = password_hash($newPass, PASSWORD_DEFAULT);
    $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
    $upd->execute([$newHash, $admin['id']]);

    og_log_activity('password_changed', $admin['username'], 'user', (string) $admin['id']);
    og_json(['ok' => true, 'message' => 'Password updated successfully.']);
}

og_json(['ok' => false, 'error' => 'Invalid auth action.'], 400);
