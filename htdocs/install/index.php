<?php
/**
 * ONLINE GALLERY - Personalized Setup Wizard (/install/)
 *
 * ONLINE GALLERY is proprietary software developed by Memorable × AK33Studios.
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

define('OG_ROOT', dirname(__DIR__));
require_once OG_ROOT . '/includes/bootstrap.php';

og_send_security_headers(false);
$installed = og_is_installed();
$branding = og_get_branding();
$baseUrl = og_base_path();
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Setup Wizard — <?= e(OG_DEV_PRODUCT) ?></title>
  <link rel="stylesheet" href="<?= e(og_url('assets/css/theme.css')) ?>">
  <style>
    .install-shell {
      max-width: 960px;
      margin: 0 auto;
      padding: 32px 18px 48px;
      min-height: calc(100vh - 90px);
    }
    .install-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 16px;
      margin-bottom: 26px;
    }
    .install-brand {
      display: flex;
      align-items: center;
      gap: 14px;
    }
    .install-brand h1 {
      margin: 0;
      font-size: 20px;
      letter-spacing: 0.12em;
      text-transform: uppercase;
    }
    .install-brand p {
      margin: 2px 0 0;
      font-size: 12.5px;
      color: var(--text-secondary);
    }
    .stepper {
      display: grid;
      grid-template-columns: repeat(8, 1fr);
      gap: 6px;
      margin-bottom: 24px;
    }
    .step-pill {
      padding: 8px 6px;
      border-radius: 10px;
      border: 1px solid var(--border-subtle);
      background: var(--bg-secondary);
      text-align: center;
      font-size: 11px;
      color: var(--text-muted);
      transition: all var(--transition);
    }
    .step-pill strong { display: block; font-size: 12px; color: var(--text-secondary); }
    .step-pill.is-active {
      border-color: var(--accent-silver);
      background: var(--accent-silver-dim);
      color: var(--text-primary);
    }
    .step-pill.is-active strong { color: var(--text-primary); }
    .step-pill.is-done {
      border-color: rgba(34, 197, 94, 0.35);
      background: var(--success-bg);
      color: #86efac;
    }
    .grid-2 {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 16px;
    }
    .check-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 10px 14px;
      border-radius: var(--radius-sm);
      border: 1px solid var(--border-subtle);
      background: var(--bg-secondary);
      margin-bottom: 8px;
      font-size: 13.5px;
    }
    .preview-card {
      background: linear-gradient(145deg, #121215, #0a0a0c);
      border: 1px solid var(--border-strong);
      border-radius: var(--radius-md);
      padding: 20px;
      text-align: center;
    }
    .preview-logo-box {
      width: 64px;
      height: 64px;
      border-radius: 16px;
      margin: 0 auto 12px;
      background: var(--bg-elevated);
      border: 1px solid var(--border-subtle);
      display: flex;
      align-items: center;
      justify-content: center;
      overflow: hidden;
    }
    .preview-logo-box img { width: 100%; height: 100%; object-fit: cover; }
    .wizard-actions {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      margin-top: 24px;
      padding-top: 18px;
      border-top: 1px solid var(--border-subtle);
    }
    .strength-bar {
      height: 5px;
      border-radius: 99px;
      background: var(--bg-elevated);
      overflow: hidden;
      margin-top: 6px;
    }
    .strength-fill {
      height: 100%;
      width: 0%;
      transition: width 0.25s ease, background 0.25s ease;
    }
    .install-log-list {
      list-style: none;
      padding: 0;
      margin: 14px 0 0;
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    .install-log-list li {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 10px 14px;
      border-radius: var(--radius-sm);
      background: var(--bg-secondary);
      border: 1px solid var(--border-subtle);
      font-size: 13.5px;
    }
    .ready-hero {
      text-align: center;
      padding: 28px 16px;
    }
    .ready-hero h2 {
      font-size: clamp(24px, 4vw, 34px);
      letter-spacing: 0.08em;
      margin: 12px 0 8px;
    }
    .inf-guide-svg {
      width: 100%;
      max-width: 100%;
      height: auto;
      border-radius: var(--radius-sm);
      border: 1px solid var(--border-subtle);
      background: #0d0d10;
      margin-bottom: 16px;
    }
    @media (max-width: 760px) {
      .stepper { grid-template-columns: repeat(4, 1fr); }
      .grid-2 { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>
  <div class="install-shell">
    <header class="install-header">
      <div class="install-brand">
        <svg class="og-aperture-svg" viewBox="0 0 64 64" fill="none" aria-hidden="true">
          <circle cx="32" cy="32" r="28" stroke="currentColor" stroke-width="2.2" opacity="0.9"/>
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
        <div>
          <h1><?= e(OG_DEV_PRODUCT) ?></h1>
          <p><?= e(OG_DEV_COLLAB) ?> · Installation Wizard</p>
        </div>
      </div>
      <?= og_render_credit_badge() ?>
    </header>

    <?php if ($installed): ?>
      <div class="og-card ready-hero">
        <span class="og-badge og-badge-ok">Installer Locked</span>
        <h2><?= e($branding['site_name']) ?> is Already Installed</h2>
        <p style="color: var(--text-secondary); max-width: 560px; margin: 0 auto 22px;">
          For your security, the setup wizard is disabled because <code>/config/installed.lock</code> is active.
          To reinstall, remove <code>installed.lock</code> manually via File Manager or FTP.
        </p>
        <div style="display:flex; gap:12px; justify-content:center; flex-wrap:wrap;">
          <a class="og-btn og-btn-primary" href="<?= e(og_url('/')) ?>">Open My Gallery</a>
          <a class="og-btn" href="<?= e(og_url('/?login=1')) ?>">Administrator Login</a>
        </div>
      </div>
    <?php else: ?>
      <nav class="stepper" id="wizardStepper" aria-label="Installation steps">
        <div class="step-pill is-active" data-step="1"><strong>1</strong>Compatibility</div>
        <div class="step-pill" data-step="2"><strong>2</strong>Branding</div>
        <div class="step-pill" data-step="3"><strong>3</strong>Database</div>
        <div class="step-pill" data-step="4"><strong>4</strong>Storage</div>
        <div class="step-pill" data-step="5"><strong>5</strong>Admin</div>
        <div class="step-pill" data-step="6"><strong>6</strong>Credits</div>
        <div class="step-pill" data-step="7"><strong>7</strong>Install</div>
        <div class="step-pill" data-step="8"><strong>8</strong>Ready</div>
      </nav>

      <main class="og-card">
        <div id="wizardAlert" class="og-alert og-alert-danger hidden"></div>

        <!-- STEP 1: Welcome & Hosting Compatibility -->
        <section class="wizard-step" data-step="1">
          <h2 style="margin-top:0;">Step 1 — Welcome &amp; Hosting Compatibility</h2>
          <p style="color:var(--text-secondary);">
            Welcome to <strong>ONLINE GALLERY</strong>, engineered specifically for InfinityFree shared hosting.
            Let's verify PHP 8.x, MySQL PDO, folder permissions, and upload limits before continuing.
          </p>
          <div id="envChecksBox">
            <p style="color:var(--text-muted);">Checking server environment...</p>
          </div>
          <div class="wizard-actions">
            <button type="button" class="og-btn" id="btnRecheckEnv">Re-check Environment</button>
            <button type="button" class="og-btn og-btn-primary" id="btnStep1Next">Continue to Branding →</button>
          </div>
        </section>

        <!-- STEP 2: Website Name & Branding -->
        <section class="wizard-step hidden" data-step="2">
          <h2 style="margin-top:0;">Step 2 — Personalized Gallery Identity</h2>
          <p style="color:var(--text-secondary);">
            Choose your personal website name, tagline, and optional logo. Custom branding appears across your
            gallery, loading screen, login page, and shared links while keeping permanent memorables, AK33Studios &amp; BB's Editz credits intact.
          </p>
          <div class="grid-2">
            <div>
              <div class="og-field">
                <label class="og-label" for="siteName">Website / Gallery Name <span style="color:#f87171;">*</span></label>
                <input class="og-input" id="siteName" type="text" maxlength="100" value="ONLINE GALLERY" placeholder="e.g., Ajay's Gallery or Our Family Memories" required>
                <span class="og-help">Examples: Ajay's Gallery, My Personal Gallery, Bharath's Memories</span>
              </div>
              <div class="og-field">
                <label class="og-label" for="siteTagline">Gallery Tagline (optional)</label>
                <input class="og-input" id="siteTagline" type="text" maxlength="140" value="Your memories. Your space. Your privacy.">
              </div>
              <div class="og-field">
                <label class="og-label" for="ownerName">Gallery Owner / Display Name (optional)</label>
                <input class="og-input" id="ownerName" type="text" maxlength="80" placeholder="e.g., Ajay">
              </div>
              <div class="og-field">
                <label class="og-label" for="siteDesc">Website Description (optional)</label>
                <textarea class="og-textarea" id="siteDesc" rows="2" maxlength="250" placeholder="Private personal photo archive"></textarea>
              </div>
              <div class="og-field">
                <label class="og-label" for="siteLogo">Custom Gallery Logo (optional PNG/JPG/WEBP, max 2 MB)</label>
                <input class="og-input" id="siteLogo" type="file" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp">
              </div>
            </div>
            <div>
              <div class="preview-card">
                <span class="og-badge" style="margin-bottom:14px;">Live Header &amp; Share Preview</span>
                <div class="preview-logo-box" id="previewLogoBox">
                  <svg class="og-aperture-svg" style="width:32px;height:32px;" viewBox="0 0 64 64" fill="none">
                    <circle cx="32" cy="32" r="26" stroke="currentColor" stroke-width="2.4"/>
                    <circle cx="32" cy="32" r="9" stroke="currentColor" stroke-width="2"/>
                  </svg>
                </div>
                <h3 id="previewTitle" style="margin:0 0 4px; font-size:20px;">ONLINE GALLERY</h3>
                <p id="previewTagline" style="margin:0 0 12px; font-size:13px; color:var(--text-secondary);">Your memories. Your space. Your privacy.</p>
                <div id="previewOwner" style="font-size:12px; color:var(--text-muted); margin-bottom:14px;"></div>
                <div style="border-top:1px solid var(--border-subtle); padding-top:10px; font-size:11px; color:var(--text-muted);">
                  Powered by memorables, AK33Studios &amp; BB's Editz
                </div>
              </div>
            </div>
          </div>
          <div class="wizard-actions">
            <button type="button" class="og-btn" data-prev="1">← Back</button>
            <button type="button" class="og-btn og-btn-primary" id="btnStep2Next">Continue to Database →</button>
          </div>
        </section>

        <!-- STEP 3: Database Credentials -->
        <section class="wizard-step hidden" data-step="3">
          <h2 style="margin-top:0;">Step 3 — MySQL Database Configuration</h2>
          <div class="og-alert og-alert-info">
            <strong>InfinityFree Notice:</strong> InfinityFree requires creating your MySQL database inside the hosting Control Panel first (PHP does not receive <code>CREATE DATABASE</code> privileges on shared hosting). Once created, enter the credentials below and our installer will automatically create all tables, indexes, and default records.
          </div>
          <svg class="inf-guide-svg" viewBox="0 0 780 120" role="img" aria-label="InfinityFree MySQL setup flow">
            <rect x="14" y="18" width="170" height="84" rx="12" fill="#16161a" stroke="rgba(255,255,255,0.16)"/>
            <text x="99" y="50" fill="#f5f5f7" font-size="13" font-weight="600" text-anchor="middle">1. Control Panel</text>
            <text x="99" y="72" fill="#9a9aa0" font-size="11" text-anchor="middle">Open MySQL Databases</text>
            <path d="M192 60 L224 60" stroke="#a1a1aa" stroke-width="2" marker-end="url(#arrow)"/>
            <rect x="232" y="18" width="170" height="84" rx="12" fill="#16161a" stroke="rgba(255,255,255,0.16)"/>
            <text x="317" y="50" fill="#f5f5f7" font-size="13" font-weight="600" text-anchor="middle">2. Create Database</text>
            <text x="317" y="72" fill="#9a9aa0" font-size="11" text-anchor="middle">e.g. epiz_12345_gallery</text>
            <path d="M410 60 L442 60" stroke="#a1a1aa" stroke-width="2"/>
            <rect x="450" y="18" width="150" height="84" rx="12" fill="#16161a" stroke="rgba(255,255,255,0.16)"/>
            <text x="525" y="50" fill="#f5f5f7" font-size="13" font-weight="600" text-anchor="middle">3. Copy Host &amp; User</text>
            <text x="525" y="72" fill="#9a9aa0" font-size="11" text-anchor="middle">sqlXXX.infinityfree.com</text>
            <path d="M608 60 L638 60" stroke="#a1a1aa" stroke-width="2"/>
            <rect x="646" y="18" width="120" height="84" rx="12" fill="#1c231e" stroke="rgba(34,197,94,0.45)"/>
            <text x="706" y="50" fill="#86efac" font-size="13" font-weight="600" text-anchor="middle">4. Auto Tables</text>
            <text x="706" y="72" fill="#a7f3d0" font-size="11" text-anchor="middle">PDO installs schema</text>
          </svg>
          <div class="grid-2">
            <div class="og-field">
              <label class="og-label" for="dbHost">MySQL Hostname</label>
              <input class="og-input" id="dbHost" type="text" placeholder="sqlXXX.infinityfree.com or localhost" value="localhost">
            </div>
            <div class="og-field">
              <label class="og-label" for="dbName">Database Name</label>
              <input class="og-input" id="dbName" type="text" placeholder="epiz_12345678_gallery">
            </div>
            <div class="og-field">
              <label class="og-label" for="dbUser">Database Username</label>
              <input class="og-input" id="dbUser" type="text" placeholder="epiz_12345678">
            </div>
            <div class="og-field">
              <label class="og-label" for="dbPass">Database Password</label>
              <input class="og-input" id="dbPass" type="password" placeholder="Hosting panel password">
            </div>
          </div>
          <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
            <button type="button" class="og-btn" id="btnTestDb">Test MySQL Connection</button>
            <span id="dbTestStatus" style="font-size:13px; color:var(--text-secondary);"></span>
          </div>
          <p class="og-help" style="margin-top:10px;">
            Prefer manual import? <code>database/install.sql</code> is also included for phpMyAdmin.
          </p>
          <div class="wizard-actions">
            <button type="button" class="og-btn" data-prev="2">← Back</button>
            <button type="button" class="og-btn og-btn-primary" id="btnStep3Next">Continue to Storage →</button>
          </div>
        </section>

        <!-- STEP 4: Storage & Security Configuration -->
        <section class="wizard-step hidden" data-step="4">
          <h2 style="margin-top:0;">Step 4 — Private Storage &amp; Security Check</h2>
          <p style="color:var(--text-secondary);">
            Original images are stored outside direct web access inside <code>/private_storage/</code> and served
            exclusively through authenticated PHP endpoints.
          </p>
          <div class="grid-2">
            <div class="og-field">
              <label class="og-label">Originals Storage Path</label>
              <input class="og-input" type="text" readonly value="<?= e(str_replace('\\', '/', OG_STORAGE_PATH . '/originals')) ?>">
            </div>
            <div class="og-field">
              <label class="og-label">Thumbnails Storage Path</label>
              <input class="og-input" type="text" readonly value="<?= e(str_replace('\\', '/', OG_STORAGE_PATH . '/thumbnails')) ?>">
            </div>
            <div class="og-field">
              <label class="og-label" for="maxUploadMb">Maximum Upload Size per Image (MB)</label>
              <input class="og-input" id="maxUploadMb" type="number" min="1" max="64" value="8">
              <span class="og-help">Recommended 8 MB for InfinityFree's individual file size cap (~10 MB).</span>
            </div>
            <div class="og-field">
              <label class="og-label">Allowed Image Formats</label>
              <div style="display:flex; flex-wrap:wrap; gap:12px; padding-top:8px;">
                <label><input type="checkbox" class="fmt-cb" value="jpg" checked> JPG</label>
                <label><input type="checkbox" class="fmt-cb" value="jpeg" checked> JPEG</label>
                <label><input type="checkbox" class="fmt-cb" value="png" checked> PNG</label>
                <label><input type="checkbox" class="fmt-cb" value="webp" checked> WEBP</label>
                <label><input type="checkbox" class="fmt-cb" value="gif" checked> GIF</label>
              </div>
            </div>
          </div>
          <div id="storageSecurityBox" class="og-alert og-alert-info">
            Click <strong>Verify Private Storage Protection</strong> to test whether Apache <code>.htaccess</code> blocks direct HTTP access to <code>/private_storage/</code>.
          </div>
          <button type="button" class="og-btn" id="btnCheckStorage">Verify Private Storage Protection</button>
          <div class="wizard-actions">
            <button type="button" class="og-btn" data-prev="3">← Back</button>
            <button type="button" class="og-btn og-btn-primary" id="btnStep4Next">Continue to Admin Account →</button>
          </div>
        </section>

        <!-- STEP 5: Administrator Account -->
        <section class="wizard-step hidden" data-step="5">
          <h2 style="margin-top:0;">Step 5 — Create Administrator Account</h2>
          <p style="color:var(--text-secondary);">
            This is a strictly private single-owner gallery. No public registration or guest browsing exists.
          </p>
          <div class="grid-2">
            <div class="og-field">
              <label class="og-label" for="adminUser">Administrator Username <span style="color:#f87171;">*</span></label>
              <input class="og-input" id="adminUser" type="text" autocomplete="username" placeholder="e.g., admin">
            </div>
            <div class="og-field">
              <label class="og-label" for="recoveryEmail">Recovery Email (optional)</label>
              <input class="og-input" id="recoveryEmail" type="email" autocomplete="email" placeholder="you@example.com">
            </div>
            <div class="og-field">
              <label class="og-label" for="adminPass">Password (min 8 chars) <span style="color:#f87171;">*</span></label>
              <input class="og-input" id="adminPass" type="password" autocomplete="new-password">
              <div class="strength-bar"><div class="strength-fill" id="passStrengthFill"></div></div>
              <span class="og-help" id="passStrengthText">Use uppercase, lowercase, numbers, and symbols.</span>
            </div>
            <div class="og-field">
              <label class="og-label" for="adminPassConfirm">Confirm Password <span style="color:#f87171;">*</span></label>
              <input class="og-input" id="adminPassConfirm" type="password" autocomplete="new-password">
            </div>
          </div>
          <div class="wizard-actions">
            <button type="button" class="og-btn" data-prev="4">← Back</button>
            <button type="button" class="og-btn og-btn-primary" id="btnStep5Next">Continue to Credits &amp; License →</button>
          </div>
        </section>

        <!-- STEP 6: Permanent Credits & Testing Notice -->
        <section class="wizard-step hidden" data-step="6">
          <h2 style="margin-top:0;">Step 6 — Credits, Free License &amp; Testing Notice</h2>
          <div class="og-card" style="background:var(--bg-secondary); margin-bottom:16px; text-align:center;">
            <div style="font-size:18px; font-weight:700; letter-spacing:0.12em;">ONLINE GALLERY v1.0.0</div>
            <div style="margin:6px 0; color:var(--text-secondary);">Credits: <strong>memorables</strong>, <strong>AK33Studios</strong> &amp; <a href="<?= e(OG_DEV_YOUTUBE) ?>" target="_blank" rel="noopener noreferrer" style="text-decoration:underline;"><strong>BB's Editz</strong></a></div>
            <div style="font-size:12.5px; color:var(--text-muted);"><?= e(OG_DEV_COPYRIGHT_LINE) ?></div>
          </div>
          <div class="og-alert og-alert-warning" style="font-size:13px; line-height:1.6;">
            <strong>Testing Disclaimer:</strong> <?= e(OG_DEV_PROPRIETARY_NOTICE) ?>
          </div>
          <label style="display:flex; align-items:flex-start; gap:10px; cursor:pointer; font-size:14px;">
            <input type="checkbox" id="ackCredits" style="margin-top:4px;">
            <span>I understand this v1 testing release is free to use at my own risk and acknowledge memorables, AK33Studios &amp; BB's Editz attribution.</span>
          </label>
          <div class="wizard-actions">
            <button type="button" class="og-btn" data-prev="5">← Back</button>
            <button type="button" class="og-btn og-btn-primary" id="btnRunInstall">Install &amp; Lock Gallery →</button>
          </div>
        </section>

        <!-- STEP 7: Installation & Verification -->
        <section class="wizard-step hidden" data-step="7">
          <h2 style="margin-top:0;">Step 7 — Installing &amp; Verifying</h2>
          <p style="color:var(--text-secondary);">Please wait while ONLINE GALLERY configures your database, secrets, storage, and security lock.</p>
          <ul class="install-log-list" id="installLogList">
            <li>⏳ Connecting to MySQL and installing schema tables...</li>
            <li>⏳ Verifying all 13 database tables and default topics...</li>
            <li>⏳ Saving personalized branding and administrator credentials...</li>
            <li>⏳ Generating application secret, configuration, and installer lock...</li>
          </ul>
        </section>

        <!-- STEP 8: Ready -->
        <section class="wizard-step hidden" data-step="8">
          <div class="ready-hero">
            <span class="og-badge og-badge-ok">Installation Complete &amp; Locked</span>
            <h2>YOUR GALLERY IS READY!</h2>
            <p id="readyGalleryName" style="font-size:22px; font-weight:600; color:var(--accent-silver-bright); margin:6px 0;"></p>
            <p style="color:var(--text-secondary); margin:0 0 18px;">Powered by memorables, AK33Studios &amp; BB's Editz</p>
            <div class="og-alert og-alert-success" style="max-width:560px; margin:0 auto 22px; text-align:left;">
              <strong>Website URL:</strong> <span id="readyUrl"></span><br>
              <strong>Verified Tables:</strong> <span id="readyTablesCount">13</span> tables created and verified.<br>
              <strong>Security Lock:</strong> <code>/config/installed.lock</code> active.
            </div>
            <div style="display:flex; gap:12px; justify-content:center; flex-wrap:wrap;">
              <a class="og-btn og-btn-primary" id="btnOpenGallery" href="<?= e(og_url('/')) ?>">Open My Gallery</a>
              <a class="og-btn" id="btnAdminLogin" href="<?= e(og_url('/?login=1')) ?>">Administrator Login</a>
            </div>
          </div>
        </section>
      </main>
    <?php endif; ?>
  </div>

  <?= og_render_permanent_footer() ?>

  <?php if (!$installed): ?>
  <script>
    window.OG_INSTALL_API = <?= json_encode(og_url('install/api.php'), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    window.OG_BASE_URL = <?= json_encode($baseUrl, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  </script>
  <script src="<?= e(og_url('install/install.js')) ?>"></script>
  <?php endif; ?>
</body>
</html>
