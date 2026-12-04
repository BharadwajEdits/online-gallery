<?php
/**
 * ONLINE GALLERY - Topics, Albums, Tags, Places & Collections API
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

define('OG_ROOT', dirname(__DIR__));
require_once OG_ROOT . '/includes/bootstrap.php';
require_once OG_ROOT . '/includes/auth.php';

og_send_security_headers(true);
$admin = og_require_admin_api();
$pdo = og_db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $type = (string) ($_GET['type'] ?? 'all');

    $data = [];
    if ($type === 'all' || $type === 'topics') {
        $data['topics'] = $pdo->query(
            'SELECT t.*, COUNT(p.id) AS photo_count
             FROM topics t
             LEFT JOIN photos p ON p.topic_id = t.id AND p.is_deleted = 0
             GROUP BY t.id
             ORDER BY t.sort_order ASC, t.name ASC'
        )->fetchAll();
    }

    if ($type === 'all' || $type === 'albums') {
        $albums = $pdo->query(
            'SELECT a.*,
                    COUNT(p.id) AS photo_count,
                    cp.uuid AS cover_uuid,
                    (SELECT p2.uuid FROM album_photos ap2 INNER JOIN photos p2 ON p2.id = ap2.photo_id WHERE ap2.album_id = a.id AND p2.is_deleted = 0 ORDER BY ap2.sort_order ASC, ap2.added_at DESC LIMIT 1) AS fallback_cover_uuid
             FROM albums a
             LEFT JOIN album_photos ap ON ap.album_id = a.id
             LEFT JOIN photos p ON p.id = ap.photo_id AND p.is_deleted = 0
             LEFT JOIN photos cp ON cp.id = a.cover_photo_id AND cp.is_deleted = 0
             GROUP BY a.id
             ORDER BY a.sort_order ASC, a.created_at DESC'
        )->fetchAll();
        foreach ($albums as &$alb) {
            $coverUuid = $alb['cover_uuid'] ?: $alb['fallback_cover_uuid'];
            $alb['cover_url'] = $coverUuid ? og_url('api/image.php?id=' . $coverUuid . '&size=thumb') : null;
            $alb['photo_count'] = (int) $alb['photo_count'];
            unset($alb['cover_uuid'], $alb['fallback_cover_uuid']);
        }
        $data['albums'] = $albums;
    }

    if ($type === 'all' || $type === 'tags') {
        $data['tags'] = $pdo->query(
            'SELECT t.*, COUNT(p.id) AS photo_count
             FROM tags t
             LEFT JOIN photo_tags pt ON pt.tag_id = t.id
             LEFT JOIN photos p ON p.id = pt.photo_id AND p.is_deleted = 0
             GROUP BY t.id
             ORDER BY photo_count DESC, t.name ASC'
        )->fetchAll();
    }

    if ($type === 'all' || $type === 'places') {
        $data['places'] = $pdo->query(
            'SELECT
                COALESCE(NULLIF(location_country, ""), "Unspecified Country") AS country,
                COALESCE(NULLIF(location_state, ""), "") AS state,
                COALESCE(NULLIF(location_city, ""), "") AS city,
                COALESCE(NULLIF(location_label, ""), "") AS label,
                COUNT(*) AS photo_count,
                MAX(uuid) AS sample_uuid,
                SUM(CASE WHEN gps_lat IS NOT NULL AND gps_lng IS NOT NULL THEN 1 ELSE 0 END) AS gps_count
             FROM photos
             WHERE is_deleted = 0
               AND (location_country IS NOT NULL OR location_city IS NOT NULL OR location_label IS NOT NULL OR (gps_lat IS NOT NULL AND gps_lng IS NOT NULL))
             GROUP BY country, state, city, label
             ORDER BY photo_count DESC'
        )->fetchAll();
        foreach ($data['places'] as &$pl) {
            $pl['sample_thumb_url'] = $pl['sample_uuid'] ? og_url('api/image.php?id=' . $pl['sample_uuid'] . '&size=thumb') : null;
            unset($pl['sample_uuid']);
        }
    }

    if ($type === 'all' || $type === 'collections') {
        $data['collections'] = $pdo->query(
            'SELECT c.*, COUNT(p.id) AS photo_count
             FROM collections c
             LEFT JOIN collection_photos cp ON cp.collection_id = c.id
             LEFT JOIN photos p ON p.id = cp.photo_id AND p.is_deleted = 0
             GROUP BY c.id
             ORDER BY c.name ASC'
        )->fetchAll();
    }

    og_json(array_merge(['ok' => true], $data));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    og_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$input = og_json_input();
og_require_csrf($input);
$action = (string) ($input['action'] ?? '');

// TOPICS
if ($action === 'create_topic') {
    $name = trim((string) ($input['name'] ?? ''));
    if ($name === '') og_json(['ok' => false, 'error' => 'Topic name is required.'], 422);
    $slug = og_slugify($name);
    $maxOrder = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM topics')->fetchColumn();
    $stmt = $pdo->prepare('INSERT INTO topics (name, slug, sort_order, is_default) VALUES (?, ?, ?, 0)');
    $stmt->execute([substr($name, 0, 80), $slug, $maxOrder + 1]);
    og_json(['ok' => true, 'id' => (int) $pdo->lastInsertId()]);
}

if ($action === 'rename_topic') {
    $id = (int) ($input['id'] ?? 0);
    $name = trim((string) ($input['name'] ?? ''));
    if ($id <= 0 || $name === '') og_json(['ok' => false, 'error' => 'Valid topic ID and name required.'], 422);
    $pdo->prepare('UPDATE topics SET name = ?, slug = ? WHERE id = ?')->execute([substr($name, 0, 80), og_slugify($name), $id]);
    og_json(['ok' => true]);
}

if ($action === 'delete_topic') {
    $id = (int) ($input['id'] ?? 0);
    $pdo->prepare('DELETE FROM topics WHERE id = ?')->execute([$id]);
    og_json(['ok' => true]);
}

// ALBUMS
if ($action === 'create_album') {
    $title = trim((string) ($input['title'] ?? ''));
    $desc = trim((string) ($input['description'] ?? ''));
    if ($title === '') og_json(['ok' => false, 'error' => 'Album title is required.'], 422);
    $slug = og_slugify($title) . '-' . bin2hex(random_bytes(2));
    $maxOrder = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM albums')->fetchColumn();
    $stmt = $pdo->prepare('INSERT INTO albums (title, slug, description, sort_order) VALUES (?, ?, ?, ?)');
    $stmt->execute([substr($title, 0, 160), $slug, $desc !== '' ? $desc : null, $maxOrder + 1]);
    $albumId = (int) $pdo->lastInsertId();
    if (!empty($input['photo_ids']) && is_array($input['photo_ids'])) {
        $ap = $pdo->prepare('INSERT IGNORE INTO album_photos (album_id, photo_id) VALUES (?, ?)');
        $first = null;
        foreach ($input['photo_ids'] as $pid) {
            $pid = (int) $pid;
            if ($pid > 0) {
                $ap->execute([$albumId, $pid]);
                $first ??= $pid;
            }
        }
        if ($first !== null) {
            $pdo->prepare('UPDATE albums SET cover_photo_id = ? WHERE id = ?')->execute([$first, $albumId]);
        }
    }
    og_json(['ok' => true, 'id' => $albumId]);
}

if ($action === 'update_album') {
    $id = (int) ($input['id'] ?? 0);
    $title = trim((string) ($input['title'] ?? ''));
    $desc = isset($input['description']) ? trim((string) $input['description']) : null;
    $coverPhotoId = !empty($input['cover_photo_id']) ? (int) $input['cover_photo_id'] : null;
    if ($id <= 0 || $title === '') og_json(['ok' => false, 'error' => 'Album ID and title are required.'], 422);
    $pdo->prepare('UPDATE albums SET title = ?, description = ?, cover_photo_id = COALESCE(?, cover_photo_id) WHERE id = ?')
        ->execute([substr($title, 0, 160), $desc !== '' ? $desc : null, $coverPhotoId, $id]);
    og_json(['ok' => true]);
}

if ($action === 'set_album_cover') {
    $albumId = (int) ($input['album_id'] ?? 0);
    $photoId = (int) ($input['photo_id'] ?? 0);
    $pdo->prepare('UPDATE albums SET cover_photo_id = ? WHERE id = ?')->execute([$photoId, $albumId]);
    og_json(['ok' => true]);
}

if ($action === 'delete_album') {
    $id = (int) ($input['id'] ?? 0);
    $pdo->prepare('DELETE FROM albums WHERE id = ?')->execute([$id]);
    og_json(['ok' => true]);
}

if ($action === 'reorder_albums') {
    $orderedIds = (array) ($input['ids'] ?? []);
    $stmt = $pdo->prepare('UPDATE albums SET sort_order = ? WHERE id = ?');
    foreach (array_values($orderedIds) as $idx => $aid) {
        $stmt->execute([$idx + 1, (int) $aid]);
    }
    og_json(['ok' => true]);
}

if ($action === 'add_album_photos') {
    $albumId = (int) ($input['album_id'] ?? 0);
    $photoIds = (array) ($input['photo_ids'] ?? []);
    $ins = $pdo->prepare('INSERT IGNORE INTO album_photos (album_id, photo_id) VALUES (?, ?)');
    foreach ($photoIds as $pid) {
        if ((int) $pid > 0) $ins->execute([$albumId, (int) $pid]);
    }
    og_json(['ok' => true]);
}

if ($action === 'remove_album_photo') {
    $albumId = (int) ($input['album_id'] ?? 0);
    $photoId = (int) ($input['photo_id'] ?? 0);
    $pdo->prepare('DELETE FROM album_photos WHERE album_id = ? AND photo_id = ?')->execute([$albumId, $photoId]);
    $pdo->prepare('UPDATE albums SET cover_photo_id = NULL WHERE id = ? AND cover_photo_id = ?')->execute([$albumId, $photoId]);
    og_json(['ok' => true]);
}

// TAGS
if ($action === 'rename_tag') {
    $id = (int) ($input['id'] ?? 0);
    $name = strtolower(trim((string) ($input['name'] ?? '')));
    if ($id <= 0 || $name === '') og_json(['ok' => false, 'error' => 'Tag ID and name required.'], 422);
    $pdo->prepare('UPDATE tags SET name = ?, slug = ? WHERE id = ?')->execute([substr($name, 0, 80), og_slugify($name), $id]);
    og_json(['ok' => true]);
}

if ($action === 'delete_tag') {
    $id = (int) ($input['id'] ?? 0);
    $pdo->prepare('DELETE FROM tags WHERE id = ?')->execute([$id]);
    og_json(['ok' => true]);
}

// COLLECTIONS
if ($action === 'create_collection') {
    $name = trim((string) ($input['name'] ?? ''));
    $desc = trim((string) ($input['description'] ?? ''));
    if ($name === '') og_json(['ok' => false, 'error' => 'Collection name required.'], 422);
    $stmt = $pdo->prepare('INSERT INTO collections (name, description) VALUES (?, ?)');
    $stmt->execute([substr($name, 0, 120), $desc !== '' ? $desc : null]);
    og_json(['ok' => true, 'id' => (int) $pdo->lastInsertId()]);
}

if ($action === 'delete_collection') {
    $id = (int) ($input['id'] ?? 0);
    $pdo->prepare('DELETE FROM collections WHERE id = ?')->execute([$id]);
    og_json(['ok' => true]);
}

if ($action === 'add_collection_photos') {
    $cid = (int) ($input['collection_id'] ?? 0);
    $pids = (array) ($input['photo_ids'] ?? []);
    $ins = $pdo->prepare('INSERT IGNORE INTO collection_photos (collection_id, photo_id) VALUES (?, ?)');
    foreach ($pids as $pid) {
        if ((int) $pid > 0) $ins->execute([$cid, (int) $pid]);
    }
    og_json(['ok' => true]);
}

og_json(['ok' => false, 'error' => 'Unknown organize action.'], 400);
