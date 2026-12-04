<?php
/**
 * ONLINE GALLERY - Secure Photo Upload & Duplicate Detection API
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

define('OG_ROOT', dirname(__DIR__));
require_once OG_ROOT . '/includes/bootstrap.php';
require_once OG_ROOT . '/includes/auth.php';
require_once OG_ROOT . '/includes/image_processor.php';

og_send_security_headers(true);
$admin = og_require_admin_api();
$pdo = og_db();
$settings = og_get_settings();

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'check_hash') {
    $hash = strtolower(trim((string) ($_GET['sha256'] ?? '')));
    if (!preg_match('/^[a-f0-9]{64}$/', $hash)) {
        og_json(['ok' => false, 'error' => 'Invalid SHA-256 hash.'], 422);
    }
    $stmt = $pdo->prepare('SELECT id, uuid, display_title, original_filename, created_at FROM photos WHERE sha256_hash = ? AND is_deleted = 0 LIMIT 1');
    $stmt->execute([$hash]);
    $dup = $stmt->fetch();
    og_json([
        'ok' => true,
        'duplicate' => (bool) $dup,
        'existing' => $dup ?: null,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    og_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

og_require_csrf();

if (empty($_FILES['photo']) || !is_array($_FILES['photo'])) {
    og_json(['ok' => false, 'error' => 'No photo file received.'], 400);
}

$file = $_FILES['photo'];
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    $errCode = (int) ($file['error'] ?? 0);
    $errMsg = match ($errCode) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Uploaded file exceeds server upload size limit.',
        UPLOAD_ERR_PARTIAL => 'File was only partially uploaded.',
        UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
        default => 'Upload failed with server error code ' . $errCode,
    };
    og_json(['ok' => false, 'error' => $errMsg], 400);
}

$maxMb = max(1, (int) ($settings['max_upload_mb'] ?? 8));
$allowedExts = array_values(array_filter(array_map('trim', explode(',', strtolower((string) ($settings['allowed_formats'] ?? 'jpg,jpeg,png,webp,gif'))))));

$originalName = basename((string) ($file['name'] ?? 'upload.jpg'));
$validation = og_validate_uploaded_image(
    (string) $file['tmp_name'],
    $originalName,
    (int) ($file['size'] ?? 0),
    $maxMb,
    $allowedExts
);

if (!$validation['ok']) {
    og_json(['ok' => false, 'error' => $validation['error']], 422);
}

$allowDup = ($_POST['allow_duplicate'] ?? '0') === '1';
if (!$allowDup) {
    $dupStmt = $pdo->prepare('SELECT id, uuid, display_title, original_filename FROM photos WHERE sha256_hash = ? AND is_deleted = 0 LIMIT 1');
    $dupStmt->execute([$validation['sha256']]);
    $dup = $dupStmt->fetch();
    if ($dup) {
        og_json([
            'ok' => false,
            'duplicate' => true,
            'existing' => $dup,
            'error' => 'Duplicate photo detected (identical SHA-256 hash to "' . $dup['display_title'] . '").',
        ], 409);
    }
}

og_ensure_storage_dirs();

$uuid = bin2hex(random_bytes(16));
$randBase = bin2hex(random_bytes(16));
$ext = $validation['ext'];
$storedFilename = $randBase . '.' . $ext;
$thumbFilename = $randBase . '_thumb.' . $ext;
$previewFilename = $randBase . '_preview.' . $ext;

$origPath = OG_STORAGE_PATH . '/originals/' . $storedFilename;
$thumbPath = OG_STORAGE_PATH . '/thumbnails/' . $thumbFilename;
$previewPath = OG_STORAGE_PATH . '/thumbnails/' . $previewFilename;

if (!@move_uploaded_file((string) $file['tmp_name'], $origPath)) {
    // Fallback for non-SAPI tests if move_uploaded_file is unavailable
    if (!@rename((string) $file['tmp_name'], $origPath) && !@copy((string) $file['tmp_name'], $origPath)) {
        og_json(['ok' => false, 'error' => 'Failed to save uploaded file into private storage.'], 500);
    }
}

$exifData = og_extract_exif($origPath, $validation['mime']);
og_create_resized_derivative($origPath, $thumbPath, $validation['mime'], 560, (int) $exifData['orientation'], 82);
og_create_resized_derivative($origPath, $previewPath, $validation['mime'], 1800, (int) $exifData['orientation'], 86);

$customName = trim((string) ($_POST['custom_filename'] ?? ''));
$displayTitle = $customName !== '' ? substr($customName, 0, 250) : pathinfo($originalName, PATHINFO_FILENAME);
if ($displayTitle === '') {
    $displayTitle = 'Photo ' . substr($uuid, 0, 8);
}

$topicId = !empty($_POST['topic_id']) && ctype_digit((string) $_POST['topic_id']) ? (int) $_POST['topic_id'] : null;
$albumId = !empty($_POST['album_id']) && ctype_digit((string) $_POST['album_id']) ? (int) $_POST['album_id'] : null;
$notes = trim((string) ($_POST['notes'] ?? ''));

try {
    $pdo->beginTransaction();

    $ins = $pdo->prepare(
        'INSERT INTO photos (
            uuid, user_id, original_filename, display_title, stored_filename,
            thumbnail_filename, preview_filename, mime_type, file_size, width, height,
            sha256_hash, topic_id, notes, taken_at, exif_json, camera_make, camera_model,
            gps_lat, gps_lng
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([
        $uuid,
        $admin['id'],
        substr($originalName, 0, 255),
        $displayTitle,
        $storedFilename,
        $thumbFilename,
        $previewFilename,
        $validation['mime'],
        $validation['size'],
        $validation['width'],
        $validation['height'],
        $validation['sha256'],
        $topicId,
        $notes !== '' ? $notes : null,
        $exifData['taken_at'],
        !empty($exifData['exif']) ? json_encode($exifData['exif'], JSON_UNESCAPED_UNICODE) : null,
        $exifData['camera_make'],
        $exifData['camera_model'],
        $exifData['gps_lat'],
        $exifData['gps_lng'],
    ]);

    $photoId = (int) $pdo->lastInsertId();

    if ($albumId !== null) {
        $ap = $pdo->prepare('INSERT IGNORE INTO album_photos (album_id, photo_id) VALUES (?, ?)');
        $ap->execute([$albumId, $photoId]);
        $cov = $pdo->prepare('UPDATE albums SET cover_photo_id = COALESCE(cover_photo_id, ?) WHERE id = ?');
        $cov->execute([$photoId, $albumId]);
    }

    $tagsRaw = trim((string) ($_POST['tags'] ?? ''));
    if ($tagsRaw !== '') {
        $tagNames = array_unique(array_filter(array_map(fn($t) => strtolower(trim($t)), explode(',', $tagsRaw))));
        $findTag = $pdo->prepare('SELECT id FROM tags WHERE slug = ? LIMIT 1');
        $insTag = $pdo->prepare('INSERT INTO tags (name, slug) VALUES (?, ?)');
        $linkTag = $pdo->prepare('INSERT IGNORE INTO photo_tags (photo_id, tag_id, is_ai_suggested) VALUES (?, ?, 0)');

        foreach ($tagNames as $tName) {
            $tName = substr($tName, 0, 80);
            $slug = og_slugify($tName);
            $findTag->execute([$slug]);
            $tid = $findTag->fetchColumn();
            if (!$tid) {
                $insTag->execute([$tName, $slug]);
                $tid = (int) $pdo->lastInsertId();
            }
            $linkTag->execute([$photoId, (int) $tid]);
        }
    }

    $pdo->commit();
    og_log_activity('photo_upload', $admin['username'], 'photo', (string) $photoId, [
        'title' => $displayTitle,
        'size' => $validation['size'],
    ]);

    og_json([
        'ok' => true,
        'photo' => [
            'id' => $photoId,
            'uuid' => $uuid,
            'display_title' => $displayTitle,
            'original_filename' => $originalName,
            'width' => $validation['width'],
            'height' => $validation['height'],
            'file_size' => $validation['size'],
            'thumb_url' => og_url('api/image.php?id=' . $uuid . '&size=thumb'),
        ],
    ], 201);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    @unlink($origPath);
    @unlink($thumbPath);
    @unlink($previewPath);
    og_json(['ok' => false, 'error' => 'Failed to save photo record.'], 500);
}
