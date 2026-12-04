<?php
/**
 * ONLINE GALLERY - Photos Query, Metadata, Bulk Actions, Trash & Duplicates API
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

/**
 * Formats a photo row into a safe DTO without exposing internal storage filenames.
 */
function og_format_photo_dto(array $row, array $tags = [], array $albums = []): array
{
    $uuid = (string) $row['uuid'];
    return [
        'id' => (int) $row['id'],
        'uuid' => $uuid,
        'original_filename' => (string) $row['original_filename'],
        'display_title' => (string) $row['display_title'],
        'mime_type' => (string) $row['mime_type'],
        'file_size' => (int) $row['file_size'],
        'width' => (int) $row['width'],
        'height' => (int) $row['height'],
        'sha256_hash' => (string) $row['sha256_hash'],
        'topic_id' => $row['topic_id'] !== null ? (int) $row['topic_id'] : null,
        'topic_name' => $row['topic_name'] ?? null,
        'is_favorite' => (int) $row['is_favorite'] === 1,
        'notes' => $row['notes'],
        'taken_at' => $row['taken_at'],
        'exif' => $row['exif_json'] ? json_decode((string) $row['exif_json'], true) : null,
        'camera_make' => $row['camera_make'],
        'camera_model' => $row['camera_model'],
        'gps_lat' => $row['gps_lat'] !== null ? (float) $row['gps_lat'] : null,
        'gps_lng' => $row['gps_lng'] !== null ? (float) $row['gps_lng'] : null,
        'location_country' => $row['location_country'],
        'location_state' => $row['location_state'],
        'location_city' => $row['location_city'],
        'location_label' => $row['location_label'],
        'ai_caption' => $row['ai_caption'],
        'ai_categories' => $row['ai_categories_json'] ? json_decode((string) $row['ai_categories_json'], true) : [],
        'ai_objects' => $row['ai_objects_json'] ? json_decode((string) $row['ai_objects_json'], true) : [],
        'ai_analyzed_at' => $row['ai_analyzed_at'],
        'view_count' => (int) $row['view_count'],
        'last_viewed_at' => $row['last_viewed_at'],
        'is_deleted' => (int) $row['is_deleted'] === 1,
        'deleted_at' => $row['deleted_at'],
        'created_at' => $row['created_at'],
        'tags' => $tags,
        'albums' => $albums,
        'thumb_url' => og_url('api/image.php?id=' . $uuid . '&size=thumb'),
        'preview_url' => og_url('api/image.php?id=' . $uuid . '&size=preview'),
        'download_url' => og_url('api/image.php?id=' . $uuid . '&size=original&download=1'),
    ];
}

function og_attach_tags_and_albums(PDO $pdo, array $rows): array
{
    if (empty($rows)) {
        return [];
    }
    $ids = array_map(fn($r) => (int) $r['id'], $rows);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $tagMap = [];
    $tStmt = $pdo->prepare(
        "SELECT pt.photo_id, t.id, t.name, t.slug, pt.is_ai_suggested
         FROM photo_tags pt
         INNER JOIN tags t ON t.id = pt.tag_id
         WHERE pt.photo_id IN ({$placeholders})
         ORDER BY t.name ASC"
    );
    $tStmt->execute($ids);
    foreach ($tStmt->fetchAll() as $tr) {
        $pid = (int) $tr['photo_id'];
        $tagMap[$pid][] = [
            'id' => (int) $tr['id'],
            'name' => (string) $tr['name'],
            'slug' => (string) $tr['slug'],
            'is_ai_suggested' => (int) $tr['is_ai_suggested'] === 1,
        ];
    }

    $albumMap = [];
    $aStmt = $pdo->prepare(
        "SELECT ap.photo_id, a.id, a.title
         FROM album_photos ap
         INNER JOIN albums a ON a.id = ap.album_id
         WHERE ap.photo_id IN ({$placeholders})
         ORDER BY a.title ASC"
    );
    $aStmt->execute($ids);
    foreach ($aStmt->fetchAll() as $ar) {
        $pid = (int) $ar['photo_id'];
        $albumMap[$pid][] = [
            'id' => (int) $ar['id'],
            'title' => (string) $ar['title'],
        ];
    }

    $out = [];
    foreach ($rows as $row) {
        $pid = (int) $row['id'];
        $out[] = og_format_photo_dto($row, $tagMap[$pid] ?? [], $albumMap[$pid] ?? []);
    }
    return $out;
}

function og_permanently_erase_photo(PDO $pdo, array $photo): void
{
    $orig = og_safe_storage_file('originals', (string) $photo['stored_filename']);
    $thumb = og_safe_storage_file('thumbnails', (string) $photo['thumbnail_filename']);
    $prev = $photo['preview_filename'] ? og_safe_storage_file('thumbnails', (string) $photo['preview_filename']) : null;
    if ($orig) @unlink($orig);
    if ($thumb) @unlink($thumb);
    if ($prev) @unlink($prev);

    $pdo->prepare('UPDATE albums SET cover_photo_id = NULL WHERE cover_photo_id = ?')->execute([$photo['id']]);
    $pdo->prepare('DELETE FROM photos WHERE id = ?')->execute([$photo['id']]);
}

function og_sync_photo_tags(PDO $pdo, int $photoId, array $tagNames): void
{
    $pdo->prepare('DELETE FROM photo_tags WHERE photo_id = ?')->execute([$photoId]);
    $find = $pdo->prepare('SELECT id FROM tags WHERE slug = ? LIMIT 1');
    $ins = $pdo->prepare('INSERT INTO tags (name, slug) VALUES (?, ?)');
    $link = $pdo->prepare('INSERT IGNORE INTO photo_tags (photo_id, tag_id, is_ai_suggested) VALUES (?, ?, 0)');

    $seen = [];
    foreach ($tagNames as $raw) {
        $name = strtolower(trim((string) $raw));
        if ($name === '') continue;
        $name = substr($name, 0, 80);
        $slug = og_slugify($name);
        if (isset($seen[$slug])) continue;
        $seen[$slug] = true;

        $find->execute([$slug]);
        $tid = $find->fetchColumn();
        if (!$tid) {
            $ins->execute([$name, $slug]);
            $tid = (int) $pdo->lastInsertId();
        }
        $link->execute([$photoId, (int) $tid]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? 'list';

    if ($action === 'get' && !empty($_GET['id'])) {
        $idParam = trim((string) $_GET['id']);
        $stmt = $pdo->prepare(
            'SELECT p.*, tp.name AS topic_name
             FROM photos p
             LEFT JOIN topics tp ON tp.id = p.topic_id
             WHERE p.user_id = ? AND (p.id = ? OR p.uuid = ?)
             LIMIT 1'
        );
        $stmt->execute([$admin['id'], ctype_digit($idParam) ? (int) $idParam : 0, $idParam]);
        $row = $stmt->fetch();
        if (!$row) {
            og_json(['ok' => false, 'error' => 'Photo not found.'], 404);
        }
        if (($_GET['track_view'] ?? '0') === '1') {
            $pdo->prepare('UPDATE photos SET view_count = view_count + 1, last_viewed_at = NOW() WHERE id = ?')
                ->execute([$row['id']]);
            $row['view_count'] = (int) $row['view_count'] + 1;
        }
        $dtos = og_attach_tags_and_albums($pdo, [$row]);
        og_json(['ok' => true, 'photo' => $dtos[0]]);
    }

    if ($action === 'duplicates') {
        $dupGroups = $pdo->query(
            'SELECT sha256_hash, COUNT(*) AS cnt
             FROM photos
             WHERE is_deleted = 0
             GROUP BY sha256_hash
             HAVING cnt > 1'
        )->fetchAll();

        $groups = [];
        $pStmt = $pdo->prepare(
            'SELECT p.*, tp.name AS topic_name
             FROM photos p
             LEFT JOIN topics tp ON tp.id = p.topic_id
             WHERE p.sha256_hash = ? AND p.is_deleted = 0
             ORDER BY p.created_at ASC'
        );
        foreach ($dupGroups as $dg) {
            $pStmt->execute([$dg['sha256_hash']]);
            $rows = $pStmt->fetchAll();
            $groups[] = [
                'sha256_hash' => $dg['sha256_hash'],
                'count' => (int) $dg['cnt'],
                'photos' => og_attach_tags_and_albums($pdo, $rows),
            ];
        }
        og_json(['ok' => true, 'groups' => $groups]);
    }

    // Standard list / filter query
    $view = (string) ($_GET['view'] ?? 'gallery');
    $sort = (string) ($_GET['sort'] ?? 'newest');
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $limit = max(1, min(100, (int) ($_GET['limit'] ?? 36)));
    $offset = ($page - 1) * $limit;

    $where = ['p.user_id = ?'];
    $params = [$admin['id']];

    if ($view === 'trash') {
        $where[] = 'p.is_deleted = 1';
    } else {
        $where[] = 'p.is_deleted = 0';
    }

    if ($view === 'favorites' || $sort === 'favorites') {
        $where[] = 'p.is_favorite = 1';
    }
    if ($view === 'recent') {
        $where[] = 'p.last_viewed_at IS NOT NULL';
    }

    if (!empty($_GET['topic_id']) && ctype_digit((string) $_GET['topic_id'])) {
        $where[] = 'p.topic_id = ?';
        $params[] = (int) $_GET['topic_id'];
    }
    if (!empty($_GET['album_id']) && ctype_digit((string) $_GET['album_id'])) {
        $where[] = 'EXISTS (SELECT 1 FROM album_photos ap WHERE ap.photo_id = p.id AND ap.album_id = ?)';
        $params[] = (int) $_GET['album_id'];
    }
    if (!empty($_GET['collection_id']) && ctype_digit((string) $_GET['collection_id'])) {
        $where[] = 'EXISTS (SELECT 1 FROM collection_photos cp WHERE cp.photo_id = p.id AND cp.collection_id = ?)';
        $params[] = (int) $_GET['collection_id'];
    }
    if (!empty($_GET['tag'])) {
        $tagFilter = trim((string) $_GET['tag']);
        $where[] = 'EXISTS (SELECT 1 FROM photo_tags pt INNER JOIN tags t ON t.id = pt.tag_id WHERE pt.photo_id = p.id AND (t.slug = ? OR t.name = ?))';
        $params[] = og_slugify($tagFilter);
        $params[] = $tagFilter;
    }
    if (!empty($_GET['country'])) {
        $where[] = 'p.location_country = ?';
        $params[] = trim((string) $_GET['country']);
    }
    if (!empty($_GET['city'])) {
        $where[] = 'p.location_city = ?';
        $params[] = trim((string) $_GET['city']);
    }
    if (!empty($_GET['q'])) {
        $q = '%' . trim((string) $_GET['q']) . '%';
        $where[] = '(p.display_title LIKE ? OR p.original_filename LIKE ? OR p.notes LIKE ? OR p.location_label LIKE ? OR p.location_city LIKE ? OR p.location_country LIKE ? OR p.ai_caption LIKE ? OR EXISTS (SELECT 1 FROM photo_tags pt2 INNER JOIN tags t2 ON t2.id = pt2.tag_id WHERE pt2.photo_id = p.id AND t2.name LIKE ?))';
        array_push($params, $q, $q, $q, $q, $q, $q, $q, $q);
    }

    $orderBy = match ($sort) {
        'oldest' => 'COALESCE(p.taken_at, p.created_at) ASC, p.id ASC',
        'uploaded' => 'p.created_at DESC, p.id DESC',
        'viewed' => 'COALESCE(p.last_viewed_at, "1970-01-01") DESC, p.view_count DESC, p.id DESC',
        default => 'COALESCE(p.taken_at, p.created_at) DESC, p.id DESC',
    };
    if ($view === 'recent') {
        $orderBy = 'p.last_viewed_at DESC, p.id DESC';
    } elseif ($view === 'trash') {
        $orderBy = 'p.deleted_at DESC, p.id DESC';
    }

    $whereSql = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM photos p WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $sql = "SELECT p.*, tp.name AS topic_name
            FROM photos p
            LEFT JOIN topics tp ON tp.id = p.topic_id
            WHERE {$whereSql}
            ORDER BY {$orderBy}
            LIMIT {$limit} OFFSET {$offset}";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    og_json([
        'ok' => true,
        'total' => $total,
        'page' => $page,
        'limit' => $limit,
        'has_more' => ($offset + count($rows)) < $total,
        'photos' => og_attach_tags_and_albums($pdo, $rows),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    og_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$input = og_json_input();
og_require_csrf($input);
$action = (string) ($input['action'] ?? '');

if ($action === 'toggle_favorite') {
    $id = (int) ($input['id'] ?? 0);
    $stmt = $pdo->prepare('UPDATE photos SET is_favorite = IF(is_favorite = 1, 0, 1) WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $admin['id']]);
    $chk = $pdo->prepare('SELECT is_favorite FROM photos WHERE id = ? AND user_id = ? LIMIT 1');
    $chk->execute([$id, $admin['id']]);
    $val = (int) $chk->fetchColumn();
    og_json(['ok' => true, 'is_favorite' => $val === 1]);
}

if ($action === 'update_meta') {
    $id = (int) ($input['id'] ?? 0);
    $chk = $pdo->prepare('SELECT id FROM photos WHERE id = ? AND user_id = ? LIMIT 1');
    $chk->execute([$id, $admin['id']]);
    if (!$chk->fetch()) {
        og_json(['ok' => false, 'error' => 'Photo not found.'], 404);
    }

    $title = trim((string) ($input['display_title'] ?? ''));
    if ($title === '') {
        og_json(['ok' => false, 'error' => 'Title cannot be empty.'], 422);
    }
    $topicId = !empty($input['topic_id']) ? (int) $input['topic_id'] : null;
    $notes = isset($input['notes']) ? trim((string) $input['notes']) : null;
    $country = isset($input['location_country']) ? trim((string) $input['location_country']) : null;
    $state = isset($input['location_state']) ? trim((string) $input['location_state']) : null;
    $city = isset($input['location_city']) ? trim((string) $input['location_city']) : null;
    $label = isset($input['location_label']) ? trim((string) $input['location_label']) : null;
    $lat = (isset($input['gps_lat']) && $input['gps_lat'] !== '' && is_numeric($input['gps_lat'])) ? round((float) $input['gps_lat'], 7) : null;
    $lng = (isset($input['gps_lng']) && $input['gps_lng'] !== '' && is_numeric($input['gps_lng'])) ? round((float) $input['gps_lng'], 7) : null;

    $upd = $pdo->prepare(
        'UPDATE photos SET
            display_title = ?, topic_id = ?, notes = ?,
            location_country = ?, location_state = ?, location_city = ?, location_label = ?,
            gps_lat = ?, gps_lng = ?
         WHERE id = ? AND user_id = ?'
    );
    $upd->execute([
        substr($title, 0, 255),
        $topicId,
        $notes !== '' ? $notes : null,
        $country !== '' ? substr($country, 0, 100) : null,
        $state !== '' ? substr($state, 0, 100) : null,
        $city !== '' ? substr($city, 0, 100) : null,
        $label !== '' ? substr($label, 0, 190) : null,
        $lat,
        $lng,
        $id,
        $admin['id'],
    ]);

    if (isset($input['tags']) && is_array($input['tags'])) {
        og_sync_photo_tags($pdo, $id, $input['tags']);
    }

    og_json(['ok' => true, 'message' => 'Photo details updated.']);
}

if ($action === 'soft_delete') {
    $id = (int) ($input['id'] ?? 0);
    $pdo->prepare('UPDATE photos SET is_deleted = 1, deleted_at = NOW() WHERE id = ? AND user_id = ?')->execute([$id, $admin['id']]);
    og_log_activity('photo_trash', $admin['username'], 'photo', (string) $id);
    og_json(['ok' => true]);
}

if ($action === 'restore') {
    $id = (int) ($input['id'] ?? 0);
    $pdo->prepare('UPDATE photos SET is_deleted = 0, deleted_at = NULL WHERE id = ? AND user_id = ?')->execute([$id, $admin['id']]);
    og_json(['ok' => true]);
}

if ($action === 'permanent_delete') {
    $id = (int) ($input['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM photos WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$id, $admin['id']]);
    $photo = $stmt->fetch();
    if ($photo) {
        og_permanently_erase_photo($pdo, $photo);
        og_log_activity('photo_delete_permanent', $admin['username'], 'photo', (string) $id);
    }
    og_json(['ok' => true]);
}

if ($action === 'empty_trash') {
    $stmt = $pdo->prepare('SELECT * FROM photos WHERE user_id = ? AND is_deleted = 1');
    $stmt->execute([$admin['id']]);
    $rows = $stmt->fetchAll();
    foreach ($rows as $row) {
        og_permanently_erase_photo($pdo, $row);
    }
    og_log_activity('trash_emptied', $admin['username'], 'trash', null, ['count' => count($rows)]);
    og_json(['ok' => true, 'deleted_count' => count($rows)]);
}

if ($action === 'bulk_action') {
    $ids = array_values(array_filter(array_map('intval', (array) ($input['ids'] ?? []))));
    $op = (string) ($input['op'] ?? '');
    if (empty($ids)) {
        og_json(['ok' => false, 'error' => 'No photos selected.'], 422);
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));

    if ($op === 'favorite' || $op === 'unfavorite') {
        $val = $op === 'favorite' ? 1 : 0;
        $stmt = $pdo->prepare("UPDATE photos SET is_favorite = ? WHERE user_id = ? AND id IN ({$ph})");
        $stmt->execute(array_merge([$val, $admin['id']], $ids));
    } elseif ($op === 'soft_delete') {
        $stmt = $pdo->prepare("UPDATE photos SET is_deleted = 1, deleted_at = NOW() WHERE user_id = ? AND id IN ({$ph})");
        $stmt->execute(array_merge([$admin['id']], $ids));
        og_log_activity('bulk_trash', $admin['username'], 'photo', null, ['count' => count($ids)]);
    } elseif ($op === 'restore') {
        $stmt = $pdo->prepare("UPDATE photos SET is_deleted = 0, deleted_at = NULL WHERE user_id = ? AND id IN ({$ph})");
        $stmt->execute(array_merge([$admin['id']], $ids));
    } elseif ($op === 'permanent_delete') {
        $stmt = $pdo->prepare("SELECT * FROM photos WHERE user_id = ? AND id IN ({$ph})");
        $stmt->execute(array_merge([$admin['id']], $ids));
        foreach ($stmt->fetchAll() as $row) {
            og_permanently_erase_photo($pdo, $row);
        }
        og_log_activity('bulk_delete_permanent', $admin['username'], 'photo', null, ['count' => count($ids)]);
    } elseif ($op === 'assign_topic') {
        $topicId = !empty($input['topic_id']) ? (int) $input['topic_id'] : null;
        $stmt = $pdo->prepare("UPDATE photos SET topic_id = ? WHERE user_id = ? AND id IN ({$ph})");
        $stmt->execute(array_merge([$topicId, $admin['id']], $ids));
    } elseif ($op === 'assign_album') {
        $albumId = (int) ($input['album_id'] ?? 0);
        if ($albumId <= 0) {
            og_json(['ok' => false, 'error' => 'Invalid album selected.'], 422);
        }
        $ins = $pdo->prepare('INSERT IGNORE INTO album_photos (album_id, photo_id) VALUES (?, ?)');
        foreach ($ids as $pid) {
            $ins->execute([$albumId, $pid]);
        }
        $pdo->prepare('UPDATE albums SET cover_photo_id = COALESCE(cover_photo_id, ?) WHERE id = ?')->execute([$ids[0], $albumId]);
    } elseif ($op === 'add_tags') {
        $tags = array_filter(array_map(fn($t) => strtolower(trim((string) $t)), (array) ($input['tags'] ?? [])));
        $find = $pdo->prepare('SELECT id FROM tags WHERE slug = ? LIMIT 1');
        $ins = $pdo->prepare('INSERT INTO tags (name, slug) VALUES (?, ?)');
        $link = $pdo->prepare('INSERT IGNORE INTO photo_tags (photo_id, tag_id, is_ai_suggested) VALUES (?, ?, 0)');
        foreach ($tags as $tName) {
            $slug = og_slugify($tName);
            $find->execute([$slug]);
            $tid = $find->fetchColumn();
            if (!$tid) {
                $ins->execute([substr($tName, 0, 80), $slug]);
                $tid = (int) $pdo->lastInsertId();
            }
            foreach ($ids as $pid) {
                $link->execute([$pid, (int) $tid]);
            }
        }
    } else {
        og_json(['ok' => false, 'error' => 'Unsupported bulk operation.'], 400);
    }

    og_json(['ok' => true, 'affected' => count($ids)]);
}

og_json(['ok' => false, 'error' => 'Invalid photos action.'], 400);
