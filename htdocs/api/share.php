<?php
/**
 * ONLINE GALLERY - Private Expiring Share Links API
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

define('OG_ROOT', dirname(__DIR__));
require_once OG_ROOT . '/includes/bootstrap.php';
require_once OG_ROOT . '/includes/auth.php';

og_send_security_headers(true);

if (!og_is_installed()) {
    og_json(['ok' => false, 'error' => 'Not installed.'], 503);
}

$pdo = og_db();
$action = $_GET['action'] ?? ($_POST['action'] ?? '');

// Public endpoint: unlock a password-protected share link
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'unlock') {
    $input = og_json_input();
    $token = trim((string) ($input['token'] ?? ''));
    $password = (string) ($input['password'] ?? '');

    if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/', $token)) {
        og_json(['ok' => false, 'error' => 'Invalid share token.'], 400);
    }

    $stmt = $pdo->prepare('SELECT * FROM share_links WHERE token = ? LIMIT 1');
    $stmt->execute([$token]);
    $share = $stmt->fetch();

    if (!$share || (int) $share['is_revoked'] === 1 || (!empty($share['expires_at']) && strtotime((string) $share['expires_at']) <= time())) {
        og_json(['ok' => false, 'error' => 'Share link has expired or been revoked.'], 410);
    }

    if (!empty($share['password_hash']) && !password_verify($password, (string) $share['password_hash'])) {
        og_json(['ok' => false, 'error' => 'Incorrect share password.'], 403);
    }

    og_start_session();
    $_SESSION['og_share_unlocked'][$token] = true;
    og_json(['ok' => true]);
}

// All remaining operations require administrator authentication
$admin = og_require_admin_api();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $pdo->query(
        'SELECT s.*,
                p.display_title AS photo_title, p.uuid AS photo_uuid,
                a.title AS album_title
         FROM share_links s
         LEFT JOIN photos p ON p.id = s.photo_id
         LEFT JOIN albums a ON a.id = s.album_id
         ORDER BY s.created_at DESC'
    )->fetchAll();

    $now = time();
    $links = [];
    foreach ($rows as $r) {
        $isExpired = !empty($r['expires_at']) && strtotime((string) $r['expires_at']) <= $now;
        $limitReached = $r['max_visits'] !== null && (int) $r['visit_count'] >= (int) $r['max_visits'];
        $status = ((int) $r['is_revoked'] === 1)
            ? 'revoked'
            : (($isExpired || $limitReached) ? 'expired' : 'active');

        $links[] = [
            'id' => (int) $r['id'],
            'token' => (string) $r['token'],
            'share_url' => og_full_url('share/' . $r['token']),
            'resource_type' => (string) $r['resource_type'],
            'photo_id' => $r['photo_id'] !== null ? (int) $r['photo_id'] : null,
            'album_id' => $r['album_id'] !== null ? (int) $r['album_id'] : null,
            'target_title' => $r['resource_type'] === 'photo' ? ($r['photo_title'] ?? 'Photo') : ($r['album_title'] ?? 'Album'),
            'label' => $r['label'],
            'has_password' => !empty($r['password_hash']),
            'allow_download' => (int) $r['allow_download'] === 1,
            'viewer_only' => (int) $r['viewer_only'] === 1,
            'expose_gps' => (int) $r['expose_gps'] === 1,
            'max_visits' => $r['max_visits'] !== null ? (int) $r['max_visits'] : null,
            'visit_count' => (int) $r['visit_count'],
            'expires_at' => $r['expires_at'],
            'is_revoked' => (int) $r['is_revoked'] === 1,
            'status' => $status,
            'created_at' => $r['created_at'],
            'last_accessed_at' => $r['last_accessed_at'],
        ];
    }

    og_json(['ok' => true, 'shares' => $links]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    og_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$input = og_json_input();
og_require_csrf($input);
$action = (string) ($input['action'] ?? '');

if ($action === 'create') {
    $resourceType = (string) ($input['resource_type'] ?? 'photo');
    $photoId = !empty($input['photo_id']) ? (int) $input['photo_id'] : null;
    $albumId = !empty($input['album_id']) ? (int) $input['album_id'] : null;

    if (!in_array($resourceType, ['photo', 'album'], true)) {
        og_json(['ok' => false, 'error' => 'Invalid share resource type.'], 422);
    }
    if ($resourceType === 'photo' && !$photoId) {
        og_json(['ok' => false, 'error' => 'Photo ID is required.'], 422);
    }
    if ($resourceType === 'album' && !$albumId) {
        og_json(['ok' => false, 'error' => 'Album ID is required.'], 422);
    }

    $preset = (string) ($input['expiry_preset'] ?? '7d');
    $expiresAt = match ($preset) {
        '1h' => gmdate('Y-m-d H:i:s', time() + 3600),
        '24h' => gmdate('Y-m-d H:i:s', time() + 86400),
        '7d' => gmdate('Y-m-d H:i:s', time() + 7 * 86400),
        '30d' => gmdate('Y-m-d H:i:s', time() + 30 * 86400),
        'never' => null,
        'custom' => !empty($input['custom_expires_at']) ? date('Y-m-d H:i:s', strtotime((string) $input['custom_expires_at'])) : null,
        default => gmdate('Y-m-d H:i:s', time() + 7 * 86400),
    };

    $password = trim((string) ($input['password'] ?? ''));
    $passHash = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null;
    $viewerOnly = !empty($input['viewer_only']) ? 1 : 0;
    $allowDownload = $viewerOnly ? 0 : (!empty($input['allow_download']) ? 1 : 0);
    $exposeGps = !empty($input['expose_gps']) ? 1 : 0; // Default false: do not expose exact GPS publicly
    $maxVisits = (!empty($input['max_visits']) && (int) $input['max_visits'] > 0) ? (int) $input['max_visits'] : null;
    $label = trim((string) ($input['label'] ?? ''));

    $token = bin2hex(random_bytes(18));

    $stmt = $pdo->prepare(
        'INSERT INTO share_links (
            token, resource_type, photo_id, album_id, label, password_hash,
            allow_download, viewer_only, expose_gps, max_visits, expires_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $token,
        $resourceType,
        $resourceType === 'photo' ? $photoId : null,
        $resourceType === 'album' ? $albumId : null,
        $label !== '' ? substr($label, 0, 160) : null,
        $passHash,
        $allowDownload,
        $viewerOnly,
        $exposeGps,
        $maxVisits,
        $expiresAt,
    ]);

    $id = (int) $pdo->lastInsertId();
    og_log_activity('share_created', $admin['username'], $resourceType, (string) ($photoId ?? $albumId), ['share_id' => $id]);

    og_json([
        'ok' => true,
        'share' => [
            'id' => $id,
            'token' => $token,
            'share_url' => og_full_url('share/' . $token),
            'expires_at' => $expiresAt,
        ],
    ], 201);
}

if ($action === 'revoke') {
    $id = (int) ($input['id'] ?? 0);
    $pdo->prepare('UPDATE share_links SET is_revoked = 1, revoked_at = NOW() WHERE id = ?')->execute([$id]);
    og_log_activity('share_revoked', $admin['username'], 'share', (string) $id);
    og_json(['ok' => true]);
}

if ($action === 'delete') {
    $id = (int) ($input['id'] ?? 0);
    $pdo->prepare('DELETE FROM share_links WHERE id = ?')->execute([$id]);
    og_json(['ok' => true]);
}

og_json(['ok' => false, 'error' => 'Invalid share action.'], 400);
