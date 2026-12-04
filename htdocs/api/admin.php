<?php
/**
 * ONLINE GALLERY - Admin Dashboard, Logs, Settings & Metadata Backup API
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

$action = $_GET['action'] ?? ($_POST['action'] ?? 'dashboard');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'dashboard') {
        $totalPhotos = (int) $pdo->query('SELECT COUNT(*) FROM photos WHERE is_deleted = 0')->fetchColumn();
        $trashPhotos = (int) $pdo->query('SELECT COUNT(*) FROM photos WHERE is_deleted = 1')->fetchColumn();
        $totalAlbums = (int) $pdo->query('SELECT COUNT(*) FROM albums')->fetchColumn();
        $totalTopics = (int) $pdo->query('SELECT COUNT(*) FROM topics')->fetchColumn();
        $totalTags = (int) $pdo->query('SELECT COUNT(*) FROM tags')->fetchColumn();
        $storageBytes = (int) $pdo->query('SELECT COALESCE(SUM(file_size), 0) FROM photos')->fetchColumn();

        $activeShares = (int) $pdo->query(
            'SELECT COUNT(*) FROM share_links
             WHERE is_revoked = 0
               AND (expires_at IS NULL OR expires_at > NOW())
               AND (max_visits IS NULL OR visit_count < max_visits)'
        )->fetchColumn();

        $expiredShares = (int) $pdo->query(
            'SELECT COUNT(*) FROM share_links
             WHERE is_revoked = 1
                OR (expires_at IS NOT NULL AND expires_at <= NOW())
                OR (max_visits IS NOT NULL AND visit_count >= max_visits)'
        )->fetchColumn();

        $recentUploads = $pdo->query(
            'SELECT id, uuid, display_title, file_size, width, height, created_at
             FROM photos WHERE is_deleted = 0
             ORDER BY created_at DESC LIMIT 8'
        )->fetchAll();
        foreach ($recentUploads as &$ru) {
            $ru['thumb_url'] = og_url('api/image.php?id=' . $ru['uuid'] . '&size=thumb');
        }

        $logs = $pdo->query(
            'SELECT id, event_type, actor, ip_address, target_type, target_id, details_json, created_at
             FROM activity_logs ORDER BY id DESC LIMIT 20'
        )->fetchAll();

        $settings = og_get_settings();
        og_json([
            'ok' => true,
            'stats' => [
                'total_photos' => $totalPhotos,
                'trash_photos' => $trashPhotos,
                'total_albums' => $totalAlbums,
                'total_topics' => $totalTopics,
                'total_tags' => $totalTags,
                'storage_bytes' => $storageBytes,
                'storage_quota_mb' => (int) ($settings['storage_quota_mb'] ?? 4500),
                'active_shares' => $activeShares,
                'expired_shares' => $expiredShares,
            ],
            'recent_uploads' => $recentUploads,
            'logs' => $logs,
            'credits' => og_get_developer_credits(),
        ]);
    }

    if ($action === 'logs') {
        $logs = $pdo->query('SELECT * FROM activity_logs ORDER BY id DESC LIMIT 100')->fetchAll();
        og_json(['ok' => true, 'logs' => $logs]);
    }

    if ($action === 'settings') {
        $s = og_get_settings(true);
        og_json([
            'ok' => true,
            'settings' => [
                'site_name' => $s['site_name'],
                'site_tagline' => $s['site_tagline'],
                'owner_name' => $s['owner_name'],
                'site_description' => $s['site_description'],
                'has_custom_logo' => trim($s['site_logo']) !== '',
                'site_logo_url' => trim($s['site_logo']) !== '' ? og_url('api/logo.php?v=' . rawurlencode(substr(md5($s['site_logo']), 0, 8))) : '',
                'theme_mode' => $s['theme_mode'],
                'max_upload_mb' => (int) $s['max_upload_mb'],
                'allowed_formats' => $s['allowed_formats'],
                'storage_quota_mb' => (int) $s['storage_quota_mb'],
                'session_timeout_minutes' => (int) $s['session_timeout_minutes'],
                'php_upload_max' => ini_get('upload_max_filesize') ?: 'unknown',
                'php_post_max' => ini_get('post_max_size') ?: 'unknown',
            ],
            'credits' => og_get_developer_credits(),
        ]);
    }

    if ($action === 'export_metadata') {
        $s = og_get_settings(true);
        unset($s['ai_api_key']); // Never export credentials
        $export = [
            'exported_at' => gmdate('c'),
            'product' => OG_DEV_PRODUCT,
            'credits' => OG_DEV_COLLAB,
            'settings' => $s,
            'topics' => $pdo->query('SELECT * FROM topics')->fetchAll(),
            'albums' => $pdo->query('SELECT * FROM albums')->fetchAll(),
            'tags' => $pdo->query('SELECT * FROM tags')->fetchAll(),
            'collections' => $pdo->query('SELECT * FROM collections')->fetchAll(),
            'photos' => $pdo->query(
                'SELECT id, uuid, original_filename, display_title, mime_type, file_size, width, height, sha256_hash,
                        topic_id, is_favorite, notes, taken_at, camera_make, camera_model, gps_lat, gps_lng,
                        location_country, location_state, location_city, location_label, ai_caption, view_count,
                        is_deleted, created_at
                 FROM photos'
            )->fetchAll(),
        ];
        header('Content-Disposition: attachment; filename="online-gallery-metadata-' . date('Ymd-His') . '.json"');
        og_json($export);
    }

    og_json(['ok' => false, 'error' => 'Invalid admin GET action.'], 400);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    og_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

// Multipart branding update (supports custom logo upload) or JSON settings update
if ($action === 'save_branding') {
    og_require_csrf();

    // Explicitly block any attempt to pass credit override fields
    foreach (['developer_credits', 'credits', 'remove_credits', 'copyright', 'white_label'] as $forbiddenKey) {
        if (isset($_POST[$forbiddenKey])) {
            og_json(['ok' => false, 'error' => 'Developer credits and copyright notices are permanently locked and cannot be altered.'], 403);
        }
    }

    $siteName = trim((string) ($_POST['site_name'] ?? ''));
    if ($siteName === '' || mb_strlen($siteName) > 100) {
        og_json(['ok' => false, 'error' => 'Gallery Name is required (1–100 characters).'], 422);
    }

    $siteTagline = trim((string) ($_POST['site_tagline'] ?? ''));
    $ownerName = trim((string) ($_POST['owner_name'] ?? ''));
    $siteDesc = trim((string) ($_POST['site_description'] ?? ''));
    $themeMode = (($_POST['theme_mode'] ?? 'dark') === 'light') ? 'light' : 'dark';

    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute(['site_name', $siteName]);
    $stmt->execute(['site_tagline', $siteTagline !== '' ? substr($siteTagline, 0, 140) : 'Your memories. Your space. Your privacy.']);
    $stmt->execute(['owner_name', substr($ownerName, 0, 80)]);
    $stmt->execute(['site_description', substr($siteDesc, 0, 250)]);
    $stmt->execute(['theme_mode', $themeMode]);

    if (($_POST['remove_logo'] ?? '0') === '1') {
        $oldLogo = (string) (og_get_settings()['site_logo'] ?? '');
        if ($oldLogo !== '') {
            @unlink(OG_STORAGE_PATH . '/branding/' . basename($oldLogo));
        }
        $stmt->execute(['site_logo', '']);
    } elseif (!empty($_FILES['site_logo']) && ($_FILES['site_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $lf = $_FILES['site_logo'];
        $check = og_validate_uploaded_image((string) $lf['tmp_name'], (string) $lf['name'], (int) $lf['size'], 2, ['jpg', 'jpeg', 'png', 'webp']);
        if (!$check['ok']) {
            og_json(['ok' => false, 'error' => $check['error']], 422);
        }
        og_ensure_storage_dirs();
        $newLogo = 'logo_' . bin2hex(random_bytes(8)) . '.' . $check['ext'];
        $dest = OG_STORAGE_PATH . '/branding/' . $newLogo;
        if (!og_create_resized_derivative((string) $lf['tmp_name'], $dest, $check['mime'], 512, 1, 90)) {
            og_json(['ok' => false, 'error' => 'Unable to save custom logo.'], 500);
        }
        $oldLogo = (string) (og_get_settings()['site_logo'] ?? '');
        if ($oldLogo !== '') {
            @unlink(OG_STORAGE_PATH . '/branding/' . basename($oldLogo));
        }
        $stmt->execute(['site_logo', $newLogo]);
    }

    og_log_activity('branding_updated', $admin['username'], 'settings', null, ['site_name' => $siteName]);
    og_get_settings(true);
    og_json(['ok' => true, 'branding' => og_get_branding()]);
}

$input = og_json_input();
og_require_csrf($input);
$action = (string) ($input['action'] ?? $action);

if ($action === 'save_storage') {
    $maxUpload = max(1, min(64, (int) ($input['max_upload_mb'] ?? 8)));
    $quotaMb = max(100, min(500000, (int) ($input['storage_quota_mb'] ?? 4500)));
    $timeout = max(10, min(1440, (int) ($input['session_timeout_minutes'] ?? 120)));
    $formats = array_values(array_intersect(
        ['jpg', 'jpeg', 'png', 'webp', 'gif'],
        array_map('strtolower', array_map('trim', (array) ($input['allowed_formats'] ?? ['jpg', 'jpeg', 'png', 'webp', 'gif'])))
    ));
    if (empty($formats)) {
        $formats = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute(['max_upload_mb', (string) $maxUpload]);
    $stmt->execute(['storage_quota_mb', (string) $quotaMb]);
    $stmt->execute(['session_timeout_minutes', (string) $timeout]);
    $stmt->execute(['allowed_formats', implode(',', $formats)]);

    og_log_activity('storage_settings_updated', $admin['username'], 'settings');
    og_json(['ok' => true, 'message' => 'Storage and security settings updated.']);
}

og_json(['ok' => false, 'error' => 'Invalid admin POST action.'], 400);
