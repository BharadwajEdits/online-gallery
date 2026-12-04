<?php
/**
 * ONLINE GALLERY - Shared Application Entry Renderer
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

if (!defined('OG_ROOT')) {
    exit('Direct access denied.');
}

function og_render_app_page(string $initialSection = 'gallery'): void
{
    og_send_security_headers(false);

    if (!og_is_installed()) {
        header('Location: ' . og_url('install/'));
        exit;
    }

    $authenticated = og_is_authenticated();
    $branding = og_get_branding();
    $csrf = og_csrf_token();
    $siteName = $branding['site_name'];
    $tagline = $branding['site_tagline'];
    $theme = $branding['theme_mode'] === 'light' ? 'light' : 'dark';
    $skipSplash = isset($_GET['nosplash']) && $_GET['nosplash'] === '1';

    $bootData = [
        'baseUrl' => og_base_path(),
        'authenticated' => $authenticated,
        'initialSection' => $initialSection,
        'csrfToken' => $csrf,
        'branding' => $branding,
        'user' => $authenticated ? [
            'id' => (int) $_SESSION['og_admin_id'],
            'username' => (string) $_SESSION['og_admin_user'],
        ] : null,
    ];
    ?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= e($theme) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($siteName) ?> — <?= e(OG_DEV_PRODUCT) ?></title>
  <link rel="stylesheet" href="<?= e(og_url('assets/css/theme.css')) ?>">
  <link rel="stylesheet" href="<?= e(og_url('assets/css/app.css')) ?>">
</head>
<body>
  <?php if (!$skipSplash): ?>
  <div class="og-splash" id="ogSplash" aria-hidden="true">
    <div class="og-splash-logo">
      <?php if ($branding['has_custom_logo']): ?>
        <img src="<?= e($branding['site_logo_url']) ?>" alt="<?= e($siteName) ?>" style="width:100%;height:100%;object-fit:cover;border-radius:18px;border:1px solid rgba(255,255,255,0.2);">
      <?php else: ?>
        <svg viewBox="0 0 64 64" fill="none" style="width:100%;height:100%;color:#f5f5f7;">
          <circle cx="32" cy="32" r="28" stroke="currentColor" stroke-width="2.2"/>
          <g class="og-aperture-spin" stroke="currentColor" stroke-width="1.8" opacity="0.8">
            <line x1="32" y1="6" x2="43" y2="26"/>
            <line x1="56" y1="19" x2="36" y2="29"/>
            <line x1="56" y1="45" x2="36" y2="35"/>
            <line x1="32" y1="58" x2="21" y2="38"/>
            <line x1="8" y1="45" x2="28" y2="35"/>
            <line x1="8" y1="19" x2="28" y2="29"/>
          </g>
          <circle cx="32" cy="32" r="9" stroke="currentColor" stroke-width="2"/>
        </svg>
      <?php endif; ?>
    </div>
    <h1 class="og-splash-title"><?= e($siteName) ?></h1>
    <div class="og-splash-credits"><?= e(OG_DEV_COLLAB) ?></div>
    <div class="og-splash-progress-wrap">
      <div class="og-splash-progress-bar" id="ogSplashBar"></div>
    </div>
  </div>
  <?php endif; ?>

  <?php if (!$authenticated): ?>
    <main class="og-login-wrap" id="loginView">
      <div class="og-login-card">
        <div class="og-login-brand">
          <?php if ($branding['has_custom_logo']): ?>
            <img class="og-brand-logo-img" src="<?= e($branding['site_logo_url']) ?>" alt="<?= e($siteName) ?>">
          <?php else: ?>
            <svg class="og-aperture-svg" viewBox="0 0 64 64" fill="none" aria-hidden="true">
              <circle cx="32" cy="32" r="28" stroke="currentColor" stroke-width="2.2"/>
              <g class="og-aperture-spin" stroke="currentColor" stroke-width="1.8" opacity="0.75">
                <line x1="32" y1="6" x2="43" y2="26"/>
                <line x1="56" y1="19" x2="36" y2="29"/>
                <line x1="56" y1="45" x2="36" y2="35"/>
                <line x1="32" y1="58" x2="21" y2="38"/>
                <line x1="8" y1="45" x2="28" y2="35"/>
                <line x1="8" y1="19" x2="28" y2="29"/>
              </g>
              <circle cx="32" cy="32" r="9" stroke="currentColor" stroke-width="2"/>
            </svg>
          <?php endif; ?>
          <h1 class="og-login-title"><?= e($siteName) ?></h1>
          <p class="og-login-tagline"><?= e($tagline) ?></p>
          <div style="margin-top:10px;"><?= og_render_credit_badge() ?></div>
        </div>

        <div id="loginError" class="og-alert og-alert-danger hidden"></div>

        <form id="loginForm" autocomplete="on">
          <div class="og-field">
            <label class="og-label" for="loginUsername">Administrator Username</label>
            <input class="og-input" id="loginUsername" name="username" type="text" autocomplete="username" required>
          </div>
          <div class="og-field">
            <label class="og-label" for="loginPassword">Password</label>
            <input class="og-input" id="loginPassword" name="password" type="password" autocomplete="current-password" required>
          </div>
          <button type="submit" class="og-btn og-btn-primary" style="width:100%;" id="btnLoginSubmit">
            Unlock Private Gallery
          </button>
        </form>
        <p class="og-help" style="text-align:center; margin-top:14px;">
          Private administrator access only. No guest browsing or public registration.
        </p>
      </div>
    </main>
    <?= og_render_permanent_footer() ?>
  <?php else: ?>
    <div class="og-shell" id="appShell">
      <aside class="og-sidebar" id="ogSidebar">
        <div class="og-sidebar-brand">
          <?php if ($branding['has_custom_logo']): ?>
            <img class="og-brand-logo-img" style="width:38px;height:38px;border-radius:10px;" src="<?= e($branding['site_logo_url']) ?>" alt="<?= e($siteName) ?>" id="sidebarLogoImg">
          <?php else: ?>
            <svg class="og-aperture-svg" style="width:34px;height:34px;flex-shrink:0;" viewBox="0 0 64 64" fill="none">
              <circle cx="32" cy="32" r="28" stroke="currentColor" stroke-width="2.2"/>
              <circle cx="32" cy="32" r="9" stroke="currentColor" stroke-width="2"/>
            </svg>
          <?php endif; ?>
          <div>
            <h2 id="sidebarSiteName"><?= e($siteName) ?></h2>
            <span id="sidebarTagline"><?= e($tagline) ?></span>
          </div>
        </div>

        <div class="og-nav-group-label">Explore</div>
        <nav class="og-nav-list">
          <button class="og-nav-btn" data-section="dashboard">📊 Dashboard</button>
          <button class="og-nav-btn" data-section="gallery">🖼️ Gallery</button>
          <button class="og-nav-btn" data-section="favorites">❤️ Favorites</button>
          <button class="og-nav-btn" data-section="recent">🕒 Recently Viewed</button>
          <button class="og-nav-btn" data-section="albums">📚 Albums</button>
          <button class="og-nav-btn" data-section="topics">🗂️ Topics</button>
          <button class="og-nav-btn" data-section="tags">🏷️ Tags</button>
          <button class="og-nav-btn" data-section="places">📍 Places</button>
          <button class="og-nav-btn" data-section="collections">✨ Collections</button>
        </nav>

        <div class="og-nav-group-label">Manage</div>
        <nav class="og-nav-list">
          <button class="og-nav-btn" data-section="upload">⬆️ Upload Manager</button>
          <button class="og-nav-btn" data-section="ai">🤖 AI Detection</button>
          <button class="og-nav-btn" data-section="shares">🔗 Share Management</button>
          <button class="og-nav-btn" data-section="trash">🗑️ Trash</button>
        </nav>

        <div class="og-nav-group-label">System</div>
        <nav class="og-nav-list">
          <button class="og-nav-btn" data-section="storage">💾 Storage &amp; Duplicates</button>
          <button class="og-nav-btn" data-section="security">🔐 Security &amp; Logs</button>
          <button class="og-nav-btn" data-section="settings">⚙️ System Settings</button>
        </nav>
      </aside>

      <div class="og-main-col">
        <header class="og-topbar">
          <div style="display:flex; align-items:center; gap:10px; flex:1;">
            <button type="button" class="og-btn og-btn-sm og-mobile-menu-btn" id="btnMobileMenu" aria-label="Menu">☰</button>
            <div class="og-search-box">
              <span class="og-search-icon">🔍</span>
              <input type="search" id="globalSearchInput" placeholder="Search photos, tags, places, AI captions...">
            </div>
          </div>
          <div class="og-topbar-actions">
            <button type="button" class="og-btn og-btn-sm og-btn-primary" id="btnTopUpload">+ Upload</button>
            <button type="button" class="og-btn og-btn-sm" id="btnThemeToggle" title="Switch Dark / Light Theme">◐</button>
            <button type="button" class="og-btn og-btn-sm" id="btnLogout">Logout</button>
          </div>
        </header>

        <main class="og-content" id="mainContent">
          <p style="color:var(--text-muted);">Loading gallery...</p>
        </main>

        <nav class="og-mobile-nav" aria-label="Mobile quick navigation">
          <button type="button" data-section="gallery">🖼️<span>Gallery</span></button>
          <button type="button" data-section="albums">📚<span>Albums</span></button>
          <button type="button" data-section="upload">⬆️<span>Upload</span></button>
          <button type="button" data-section="shares">🔗<span>Shares</span></button>
          <button type="button" data-section="dashboard">📊<span>Admin</span></button>
        </nav>

        <?= og_render_permanent_footer() ?>
      </div>
    </div>

    <div id="bulkBar" class="og-bulk-bar hidden"></div>
    <div id="modalRoot"></div>
    <div id="lightboxRoot"></div>
  <?php endif; ?>

  <div class="og-toast-stack" id="toastStack"></div>

  <script>
    window.OG_BOOT = <?= json_encode($bootData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  </script>
  <script src="<?= e(og_url('assets/js/app.js')) ?>"></script>
</body>
</html>
    <?php
}
