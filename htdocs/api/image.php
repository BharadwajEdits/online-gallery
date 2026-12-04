<?php
/**
 * ONLINE GALLERY - Protected Private Image Delivery Endpoint
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

define('OG_ROOT', dirname(__DIR__));
require_once OG_ROOT . '/includes/bootstrap.php';
require_once OG_ROOT . '/includes/auth.php';
require_once OG_ROOT . '/includes/image_processor.php';

if (!og_is_installed()) {
    http_response_code(503);
    exit('Unavailable');
}

$idParam = trim((string) ($_GET['id'] ?? ''));
$size = (string) ($_GET['size'] ?? 'thumb');
$download = ($_GET['download'] ?? '0') === '1';
$shareToken = trim((string) ($_GET['token'] ?? ''));

if ($idParam === '' || !in_array($size, ['thumb', 'preview', 'original'], true)) {
    http_response_code(400);
    exit('Bad request');
}

$pdo = og_db();
$photo = null;
$isShareAccess = false;
$shareAllowDownload = false;

if ($shareToken !== '') {
    // Shared link authorization path
    if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/', $shareToken)) {
        http_response_code(403);
        exit('Forbidden');
    }

    $sStmt = $pdo->prepare('SELECT * FROM share_links WHERE token = ? LIMIT 1');
    $sStmt->execute([$shareToken]);
    $share = $sStmt->fetch();

    if (!$share || (int) $share['is_revoked'] === 1) {
        http_response_code(403);
        exit('Share link revoked');
    }
    if (!empty($share['expires_at']) && strtotime((string) $share['expires_at']) <= time()) {
        http_response_code(403);
        exit('Share link expired');
    }
    if ($share['max_visits'] !== null && (int) $share['visit_count'] > (int) $share['max_visits']) {
        http_response_code(403);
        exit('Share visit limit reached');
    }

    if (!empty($share['password_hash'])) {
        og_start_session();
        if (empty($_SESSION['og_share_unlocked'][$shareToken])) {
            http_response_code(403);
            exit('Password required');
        }
    }

    $shareAllowDownload = ((int) $share['allow_download'] === 1) && ((int) $share['viewer_only'] === 0);
    if ($download && !$shareAllowDownload) {
        http_response_code(403);
        exit('Downloads are disabled for this share link');
    }
    // Viewer-only mode restricts direct original file fetches unless download is permitted
    if ($size === 'original' && !$shareAllowDownload) {
        $size = 'preview';
    }

    if ($share['resource_type'] === 'photo') {
        $pStmt = $pdo->prepare(
            'SELECT * FROM photos WHERE id = ? AND (id = ? OR uuid = ?) AND is_deleted = 0 LIMIT 1'
        );
        $pStmt->execute([$share['photo_id'], ctype_digit($idParam) ? (int) $idParam : 0, $idParam]);
        $photo = $pStmt->fetch();
    } else {
        $pStmt = $pdo->prepare(
            'SELECT p.* FROM photos p
             INNER JOIN album_photos ap ON ap.photo_id = p.id
             WHERE ap.album_id = ? AND (p.id = ? OR p.uuid = ?) AND p.is_deleted = 0
             LIMIT 1'
        );
        $pStmt->execute([$share['album_id'], ctype_digit($idParam) ? (int) $idParam : 0, $idParam]);
        $photo = $pStmt->fetch();
    }
    $isShareAccess = true;
} else {
    // Authenticated administrator session authorization path
    if (!og_is_authenticated()) {
        http_response_code(401);
        exit('Unauthorized');
    }
    $adminId = (int) $_SESSION['og_admin_id'];
    $pStmt = $pdo->prepare(
        'SELECT * FROM photos WHERE user_id = ? AND (id = ? OR uuid = ?) LIMIT 1'
    );
    $pStmt->execute([$adminId, ctype_digit($idParam) ? (int) $idParam : 0, $idParam]);
    $photo = $pStmt->fetch();
}

if (!$photo) {
    http_response_code(404);
    exit('Not found');
}

// Resolve requested file safely without directory traversal
$filePath = null;
if ($size === 'thumb') {
    $filePath = og_safe_storage_file('thumbnails', (string) $photo['thumbnail_filename']);
} elseif ($size === 'preview') {
    $preview = (string) ($photo['preview_filename'] ?: $photo['thumbnail_filename']);
    $filePath = og_safe_storage_file('thumbnails', $preview);
}

if ($filePath === null && ($size === 'original' || !$filePath)) {
    $filePath = og_safe_storage_file('originals', (string) $photo['stored_filename']);
}

if ($filePath === null || !is_file($filePath)) {
    http_response_code(404);
    exit('Image file unavailable');
}

$mime = (string) $photo['mime_type'];
if (!isset(OG_MIME_MAP[$mime])) {
    http_response_code(403);
    exit('Forbidden MIME');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($filePath));
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

if ($download) {
    $safeName = preg_replace('/[^A-Za-z0-9._ -]/', '_', (string) $photo['original_filename']);
    header('Content-Disposition: attachment; filename="' . ($safeName ?: ('photo.' . OG_MIME_MAP[$mime])) . '"');
    header('Cache-Control: private, no-store, no-cache, must-revalidate');
} else {
    header('Content-Disposition: inline');
    if ($isShareAccess || $size === 'original') {
        header('Cache-Control: private, no-store, max-age=0');
    } else {
        header('Cache-Control: private, max-age=3600');
    }
}

readfile($filePath);
exit;
