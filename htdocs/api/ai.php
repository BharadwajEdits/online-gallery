<?php
/**
 * ONLINE GALLERY - AI Image Detection & Settings API
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

define('OG_ROOT', dirname(__DIR__));
require_once OG_ROOT . '/includes/bootstrap.php';
require_once OG_ROOT . '/includes/auth.php';
require_once OG_ROOT . '/includes/image_processor.php';
require_once OG_ROOT . '/includes/ai_service.php';

og_send_security_headers(true);
$admin = og_require_admin_api();
$pdo = og_db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $settings = og_get_settings(true);
    og_json([
        'ok' => true,
        'ai' => [
            'enabled' => ($settings['ai_enabled'] ?? '0') === '1',
            'provider' => (string) ($settings['ai_provider'] ?? 'none'),
            'model' => (string) ($settings['ai_model'] ?? ''),
            'endpoint' => (string) ($settings['ai_endpoint'] ?? ''),
            'has_api_key' => trim((string) ($settings['ai_api_key'] ?? '')) !== '',
        ],
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    og_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$input = og_json_input();
og_require_csrf($input);
$action = (string) ($input['action'] ?? '');

if ($action === 'save_settings') {
    $enabled = !empty($input['enabled']) ? '1' : '0';
    $provider = in_array((string) ($input['provider'] ?? 'none'), ['none', 'openai', 'gemini', 'custom'], true)
        ? (string) $input['provider']
        : 'none';
    $model = trim((string) ($input['model'] ?? ''));
    $endpoint = trim((string) ($input['endpoint'] ?? ''));
    $apiKey = isset($input['api_key']) ? trim((string) $input['api_key']) : null;

    if ($enabled === '1' && $provider === 'none') {
        og_json(['ok' => false, 'error' => 'Select an AI provider before enabling external AI detection.'], 422);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute(['ai_enabled', $enabled]);
    $stmt->execute(['ai_provider', $provider]);
    $stmt->execute(['ai_model', $model]);
    $stmt->execute(['ai_endpoint', $endpoint]);
    if ($apiKey !== null && $apiKey !== '') {
        $stmt->execute(['ai_api_key', $apiKey]);
    } elseif (!empty($input['clear_api_key'])) {
        $stmt->execute(['ai_api_key', '']);
    }

    og_log_activity('ai_settings_updated', $admin['username'], 'settings', null, ['enabled' => $enabled, 'provider' => $provider]);
    og_json(['ok' => true, 'message' => 'AI detection settings saved securely server-side.']);
}

if ($action === 'analyze') {
    $photoId = (int) ($input['photo_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM photos WHERE id = ? AND user_id = ? AND is_deleted = 0 LIMIT 1');
    $stmt->execute([$photoId, $admin['id']]);
    $photo = $stmt->fetch();
    if (!$photo) {
        og_json(['ok' => false, 'error' => 'Photo not found.'], 404);
    }

    $res = og_ai_analyze_photo($photo);
    if (!$res['ok']) {
        og_json($res, !empty($res['configured']) ? 502 : 400);
    }

    $ai = $res['result'];
    $topicId = null;
    if (!empty($ai['suggested_topic'])) {
        $tStmt = $pdo->prepare('SELECT id FROM topics WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $tStmt->execute([$ai['suggested_topic']]);
        $foundTopic = $tStmt->fetchColumn();
        if ($foundTopic) {
            $topicId = (int) $foundTopic;
        }
    }

    $upd = $pdo->prepare(
        'UPDATE photos SET
            ai_caption = ?,
            ai_categories_json = ?,
            ai_objects_json = ?,
            ai_analyzed_at = NOW(),
            topic_id = COALESCE(topic_id, ?)
         WHERE id = ?'
    );
    $upd->execute([
        $ai['caption'],
        json_encode($ai['categories'], JSON_UNESCAPED_UNICODE),
        json_encode($ai['objects'], JSON_UNESCAPED_UNICODE),
        $topicId,
        $photoId,
    ]);

    // Store suggested tags
    $findTag = $pdo->prepare('SELECT id FROM tags WHERE slug = ? LIMIT 1');
    $insTag = $pdo->prepare('INSERT INTO tags (name, slug) VALUES (?, ?)');
    $linkTag = $pdo->prepare('INSERT IGNORE INTO photo_tags (photo_id, tag_id, is_ai_suggested) VALUES (?, ?, 1)');
    foreach ($ai['suggested_tags'] as $tag) {
        $slug = og_slugify($tag);
        $findTag->execute([$slug]);
        $tid = $findTag->fetchColumn();
        if (!$tid) {
            $insTag->execute([substr($tag, 0, 80), $slug]);
            $tid = (int) $pdo->lastInsertId();
        }
        $linkTag->execute([$photoId, (int) $tid]);
    }

    og_log_activity('ai_photo_analyzed', $admin['username'], 'photo', (string) $photoId);
    og_json(['ok' => true, 'result' => $ai]);
}

og_json(['ok' => false, 'error' => 'Invalid AI action.'], 400);
