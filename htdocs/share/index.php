<?php
/**
 * ONLINE GALLERY - Isolated Private Share Viewer (/share/<token>)
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

define('OG_ROOT', dirname(__DIR__));
require_once OG_ROOT . '/includes/bootstrap.php';

og_send_security_headers(false);

if (!og_is_installed()) {
    http_response_code(503);
    exit('Gallery is not installed.');
}

$branding = og_get_branding();
$siteName = $branding['site_name'];
$tagline = $branding['site_tagline'];
$token = trim((string) ($_GET['token'] ?? ''));

$pdo = og_db();
$share = null;
$status = 'invalid'; // valid, locked, expired, invalid

if (preg_match('/^[A-Za-z0-9_-]{16,64}$/', $token)) {
    $stmt = $pdo->prepare('SELECT * FROM share_links WHERE token = ? LIMIT 1');
    $stmt->execute([$token]);
    $share = $stmt->fetch();

    if ($share) {
        $isExpired = !empty($share['expires_at']) && strtotime((string) $share['expires_at']) <= time();
        $limitReached = $share['max_visits'] !== null && (int) $share['visit_count'] >= (int) $share['max_visits'];
        if ((int) $share['is_revoked'] === 1 || $isExpired || $limitReached) {
            $status = 'expired';
        } elseif (!empty($share['password_hash'])) {
            og_start_session();
            $status = !empty($_SESSION['og_share_unlocked'][$token]) ? 'valid' : 'locked';
        } else {
            $status = 'valid';
        }
    }
}

$shareTitle = $siteName;
$shareSubtitle = 'Private Shared View';
$photos = [];
$allowDownload = false;

if ($status === 'valid' && $share) {
    $pdo->prepare('UPDATE share_links SET visit_count = visit_count + 1, last_accessed_at = NOW() WHERE id = ?')
        ->execute([$share['id']]);

    $allowDownload = ((int) $share['allow_download'] === 1) && ((int) $share['viewer_only'] === 0);
    $exposeGps = (int) $share['expose_gps'] === 1;

    if ($share['resource_type'] === 'photo') {
        $pStmt = $pdo->prepare('SELECT * FROM photos WHERE id = ? AND is_deleted = 0 LIMIT 1');
        $pStmt->execute([$share['photo_id']]);
        $row = $pStmt->fetch();
        if ($row) {
            $shareTitle = (string) $row['display_title'] . ' — ' . $siteName;
            $shareSubtitle = 'Shared Photo';
            $rows = [$row];
        } else {
            $status = 'expired';
            $rows = [];
        }
    } else {
        $aStmt = $pdo->prepare('SELECT * FROM albums WHERE id = ? LIMIT 1');
        $aStmt->execute([$share['album_id']]);
        $album = $aStmt->fetch();
        if ($album) {
            $shareTitle = (string) $album['title'] . ' — ' . $siteName;
            $shareSubtitle = $album['description'] ? (string) $album['description'] : 'Shared Album';
            $pStmt = $pdo->prepare(
                'SELECT p.* FROM photos p
                 INNER JOIN album_photos ap ON ap.photo_id = p.id
                 WHERE ap.album_id = ? AND p.is_deleted = 0
                 ORDER BY ap.sort_order ASC, p.created_at DESC'
            );
            $pStmt->execute([$album['id']]);
            $rows = $pStmt->fetchAll();
        } else {
            $status = 'expired';
            $rows = [];
        }
    }

    foreach ($rows as $r) {
        $uuid = (string) $r['uuid'];
        $placeParts = array_filter([$r['location_city'], $r['location_country']]);
        $photos[] = [
            'id' => (int) $r['id'],
            'uuid' => $uuid,
            'display_title' => (string) $r['display_title'],
            'width' => (int) $r['width'],
            'height' => (int) $r['height'],
            'taken_at' => $r['taken_at'],
            'place' => !empty($placeParts) ? implode(', ', $placeParts) : null,
            'gps' => ($exposeGps && $r['gps_lat'] !== null && $r['gps_lng'] !== null) ? ($r['gps_lat'] . ', ' . $r['gps_lng']) : null,
            'thumb_url' => og_url('api/image.php?token=' . rawurlencode($token) . '&id=' . $uuid . '&size=thumb'),
            'preview_url' => og_url('api/image.php?token=' . rawurlencode($token) . '&id=' . $uuid . '&size=preview'),
            'download_url' => $allowDownload ? og_url('api/image.php?token=' . rawurlencode($token) . '&id=' . $uuid . '&size=original&download=1') : null,
        ];
    }
}

$ogImage = (!empty($photos[0]['preview_url'])) ? og_full_url('api/image.php?token=' . rawurlencode($token) . '&id=' . $photos[0]['uuid'] . '&size=thumb') : '';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= e($branding['theme_mode']) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($shareTitle) ?></title>
  <meta property="og:title" content="<?= e($shareTitle) ?>">
  <meta property="og:description" content="<?= e($tagline) ?>">
  <?php if ($ogImage !== ''): ?>
  <meta property="og:image" content="<?= e($ogImage) ?>">
  <?php endif; ?>
  <link rel="stylesheet" href="<?= e(og_url('assets/css/theme.css')) ?>">
  <link rel="stylesheet" href="<?= e(og_url('assets/css/app.css')) ?>">
</head>
<body>
  <header class="og-topbar">
    <div style="display:flex; align-items:center; gap:12px;">
      <?php if ($branding['has_custom_logo']): ?>
        <img class="og-brand-logo-img" style="width:36px;height:36px;border-radius:10px;" src="<?= e($branding['site_logo_url']) ?>" alt="<?= e($siteName) ?>">
      <?php else: ?>
        <svg class="og-aperture-svg" style="width:32px;height:32px;" viewBox="0 0 64 64" fill="none">
          <circle cx="32" cy="32" r="28" stroke="currentColor" stroke-width="2.2"/>
          <circle cx="32" cy="32" r="9" stroke="currentColor" stroke-width="2"/>
        </svg>
      <?php endif; ?>
      <div>
        <strong style="font-size:15px; letter-spacing:0.06em;"><?= e($siteName) ?></strong>
        <div class="og-help"><?= e($shareSubtitle) ?></div>
      </div>
    </div>
    <span class="og-badge"><?= $allowDownload ? 'View &amp; Download' : 'Viewer Only' ?></span>
  </header>

  <main class="og-content" style="min-height: calc(100vh - 160px);">
    <?php if ($status === 'expired' || $status === 'invalid'): ?>
      <div class="og-card" style="max-width:520px; margin:64px auto; text-align:center; padding:38px 26px;">
        <div style="font-size:38px; margin-bottom:10px;">⏳</div>
        <h1 style="margin:0 0 10px; font-size:24px;">Shared Link Unavailable</h1>
        <p style="color:var(--text-secondary); margin:0;">
          This private share link has expired, been revoked by the owner, or reached its maximum visit limit.
        </p>
      </div>
    <?php elseif ($status === 'locked'): ?>
      <div class="og-card" style="max-width:420px; margin:64px auto; padding:30px 24px;">
        <h2 style="margin-top:0; text-align:center;">Password Protected Share</h2>
        <p class="og-help" style="text-align:center;">Enter the access password provided by the gallery owner.</p>
        <div id="shareErr" class="og-alert og-alert-danger hidden"></div>
        <form id="shareUnlockForm">
          <div class="og-field">
            <label class="og-label" for="sharePassword">Share Password</label>
            <input class="og-input" id="sharePassword" type="password" required>
          </div>
          <button type="submit" class="og-btn og-btn-primary" style="width:100%;">Unlock Shared View</button>
        </form>
      </div>
    <?php else: ?>
      <div id="shareGalleryMount"></div>
    <?php endif; ?>
  </main>

  <div id="shareLightboxRoot"></div>
  <?= og_render_permanent_footer() ?>

  <script>
    window.OG_SHARE_BOOT = <?= json_encode([
        'status' => $status,
        'token' => $token,
        'unlockUrl' => og_url('api/share.php?action=unlock'),
        'allowDownload' => $allowDownload,
        'photos' => $photos,
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  </script>
  <script src="<?= e(og_url('assets/js/share.js')) ?>"></script>
</body>
</html>
