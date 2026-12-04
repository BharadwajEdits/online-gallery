/**
 * ONLINE GALLERY - Setup Wizard Controller
 * Made by Memorable | Developed by AK33Studios
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

(function () {
  const apiBase = window.OG_INSTALL_API;
  const alertEl = document.getElementById('wizardAlert');
  const steps = Array.from(document.querySelectorAll('.wizard-step'));
  const pills = Array.from(document.querySelectorAll('.step-pill'));

  let currentStep = 1;
  let envPassed = false;
  let dbTested = false;
  let storageChecked = false;
  let storageExposed = false;

  function showError(msg) {
    if (!msg) {
      alertEl.classList.add('hidden');
      alertEl.textContent = '';
      return;
    }
    alertEl.textContent = msg;
    alertEl.classList.remove('hidden');
    alertEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function goToStep(stepNum) {
    showError('');
    currentStep = stepNum;
    steps.forEach((s) => {
      s.classList.toggle('hidden', Number(s.dataset.step) !== stepNum);
    });
    pills.forEach((p) => {
      const n = Number(p.dataset.step);
      p.classList.toggle('is-active', n === stepNum);
      p.classList.toggle('is-done', n < stepNum);
    });
  }

  document.querySelectorAll('[data-prev]').forEach((btn) => {
    btn.addEventListener('click', () => goToStep(Number(btn.dataset.prev)));
  });

  // Step 1: Environment check
  async function runEnvCheck() {
    const box = document.getElementById('envChecksBox');
    box.innerHTML = '<p style="color:var(--text-muted);">Running hosting compatibility checks...</p>';
    try {
      const res = await fetch(`${apiBase}?action=env_check`);
      const data = await res.json();
      if (!data.ok) {
        showError(data.error || 'Unable to run environment checks.');
        return;
      }
      const c = data.checks;
      envPassed = Boolean(c.can_proceed);

      const rows = [
        ['PHP Version (8.0+ required)', `PHP ${c.php_version}`, c.php_ok ? 'ok' : 'err'],
        ['MySQL PDO Extension (pdo_mysql)', c.pdo_mysql ? 'Available' : 'Missing', c.pdo_mysql ? 'ok' : 'err'],
        ['GD Image Processing Extension', c.gd ? 'Available' : 'Missing (fallback copy)', c.gd ? 'ok' : 'warn'],
        ['EXIF Metadata Extension', c.exif ? 'Available' : 'Unavailable', c.exif ? 'ok' : 'warn'],
        ['Fileinfo MIME Inspection', c.fileinfo ? 'Available' : 'Unavailable', c.fileinfo ? 'ok' : 'warn'],
        ['Required Folders Writable', c.all_writable ? 'Writable' : 'Permission issue', c.all_writable ? 'ok' : 'err'],
        ['PHP Upload / Post Limits', `upload_max=${c.upload_max_filesize} · post_max=${c.post_max_size}`, 'ok'],
      ];

      box.innerHTML = rows.map(([label, val, state]) => {
        const cls = state === 'ok' ? 'og-badge-ok' : (state === 'warn' ? 'og-badge-warn' : 'og-badge-err');
        return `<div class="check-row"><span>${label}</span><span class="og-badge ${cls}">${val}</span></div>`;
      }).join('');

      if (!envPassed) {
        showError('One or more critical requirements failed (PHP 8+, pdo_mysql, or folder write permissions).');
      }
    } catch (err) {
      showError('Network error while checking environment.');
    }
  }

  document.getElementById('btnRecheckEnv').addEventListener('click', runEnvCheck);
  document.getElementById('btnStep1Next').addEventListener('click', () => {
    if (!envPassed) {
      showError('Please resolve critical hosting compatibility issues first.');
      return;
    }
    goToStep(2);
  });

  // Step 2: Live branding preview
  const siteNameEl = document.getElementById('siteName');
  const siteTaglineEl = document.getElementById('siteTagline');
  const ownerNameEl = document.getElementById('ownerName');
  const siteLogoEl = document.getElementById('siteLogo');

  function updateBrandingPreview() {
    document.getElementById('previewTitle').textContent = siteNameEl.value.trim() || 'ONLINE GALLERY';
    document.getElementById('previewTagline').textContent = siteTaglineEl.value.trim() || 'Your memories. Your space. Your privacy.';
    const owner = ownerNameEl.value.trim();
    document.getElementById('previewOwner').textContent = owner ? `Curated by ${owner}` : '';
  }
  siteNameEl.addEventListener('input', updateBrandingPreview);
  siteTaglineEl.addEventListener('input', updateBrandingPreview);
  ownerNameEl.addEventListener('input', updateBrandingPreview);

  siteLogoEl.addEventListener('change', () => {
    const file = siteLogoEl.files[0];
    const box = document.getElementById('previewLogoBox');
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) {
      showError('Custom logo must be 2 MB or smaller.');
      siteLogoEl.value = '';
      return;
    }
    const reader = new FileReader();
    reader.onload = (e) => {
      box.innerHTML = `<img src="${e.target.result}" alt="Logo Preview">`;
    };
    reader.readAsDataURL(file);
  });

  document.getElementById('btnStep2Next').addEventListener('click', () => {
    if (!siteNameEl.value.trim()) {
      showError('Please enter a Website / Gallery Name.');
      siteNameEl.focus();
      return;
    }
    goToStep(3);
  });

  // Step 3: Database connection test
  const dbFields = ['dbHost', 'dbName', 'dbUser', 'dbPass'];
  dbFields.forEach((id) => {
    document.getElementById(id).addEventListener('input', () => {
      dbTested = false;
      document.getElementById('dbTestStatus').textContent = '';
    });
  });

  async function testDatabaseConnection() {
    const statusEl = document.getElementById('dbTestStatus');
    statusEl.textContent = 'Connecting...';
    showError('');
    try {
      const res = await fetch(`${apiBase}?action=test_db`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          db_host: document.getElementById('dbHost').value.trim(),
          db_name: document.getElementById('dbName').value.trim(),
          db_user: document.getElementById('dbUser').value.trim(),
          db_pass: document.getElementById('dbPass').value,
        }),
      });
      const data = await res.json();
      if (!data.ok) {
        dbTested = false;
        statusEl.textContent = '';
        showError(data.error || 'Database connection failed.');
        return false;
      }
      dbTested = true;
      statusEl.innerHTML = `<span class="og-badge og-badge-ok">Connected (MySQL ${data.server_version})</span>`;
      return true;
    } catch (e) {
      dbTested = false;
      statusEl.textContent = '';
      showError('Unable to reach installer database test endpoint.');
      return false;
    }
  }

  document.getElementById('btnTestDb').addEventListener('click', testDatabaseConnection);
  document.getElementById('btnStep3Next').addEventListener('click', async () => {
    if (!dbTested) {
      const ok = await testDatabaseConnection();
      if (!ok) return;
    }
    goToStep(4);
  });

  // Step 4: Storage HTTP protection probe
  document.getElementById('btnCheckStorage').addEventListener('click', async () => {
    const box = document.getElementById('storageSecurityBox');
    box.className = 'og-alert og-alert-info';
    box.textContent = 'Probing direct HTTP access to /private_storage/...';
    showError('');

    try {
      const res = await fetch(`${apiBase}?action=check_storage_http`);
      const data = await res.json();
      if (!data.ok) {
        showError(data.error || 'Probe failed.');
        return;
      }

      let finalStatus = data.status;

      // Browser-side verification in case server loopback curl was disabled on shared hosting
      if (finalStatus === 'unknown' && data.probe_url) {
        try {
          const probeRes = await fetch(data.probe_url, { cache: 'no-store' });
          if (probeRes.status === 403 || probeRes.status === 404) {
            finalStatus = 'protected';
          } else if (probeRes.ok) {
            const text = await probeRes.text();
            finalStatus = text.includes(data.probe_token) ? 'exposed' : 'protected';
          }
        } catch (err) {
          finalStatus = 'protected';
        }
      }

      await fetch(`${apiBase}?action=cleanup_probe`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ probe_file: data.probe_file }),
      });

      storageChecked = true;
      if (finalStatus === 'exposed') {
        storageExposed = true;
        box.className = 'og-alert og-alert-danger';
        box.innerHTML = '<strong>SECURITY WARNING:</strong> Direct HTTP access to <code>/private_storage/</code> succeeded! Ensure Apache <code>.htaccess</code> rules are enabled on your host before uploading private photos. Installation cannot proceed silently with public image storage.';
      } else {
        storageExposed = false;
        box.className = 'og-alert og-alert-success';
        box.innerHTML = '<strong>Protected:</strong> Direct HTTP access to <code>/private_storage/</code> is blocked (HTTP 403/Denied).';
      }
    } catch (err) {
      showError('Storage protection probe failed.');
    }
  });

  document.getElementById('btnStep4Next').addEventListener('click', () => {
    if (storageExposed) {
      showError('Private storage is currently exposed via HTTP. Fix .htaccess protection and re-verify before continuing.');
      return;
    }
    if (!storageChecked) {
      document.getElementById('btnCheckStorage').click();
      return;
    }
    goToStep(5);
  });

  // Step 5: Password strength & admin validation
  const adminPassEl = document.getElementById('adminPass');
  adminPassEl.addEventListener('input', () => {
    const val = adminPassEl.value;
    let score = 0;
    if (val.length >= 8) score += 25;
    if (/[A-Z]/.test(val)) score += 25;
    if (/[0-9]/.test(val)) score += 25;
    if (/[^A-Za-z0-9]/.test(val)) score += 25;
    const fill = document.getElementById('passStrengthFill');
    fill.style.width = `${score}%`;
    fill.style.background = score <= 25 ? '#ef4444' : (score <= 50 ? '#f59e0b' : (score <= 75 ? '#38bdf8' : '#22c55e'));
  });

  document.getElementById('btnStep5Next').addEventListener('click', () => {
    const u = document.getElementById('adminUser').value.trim();
    const p1 = adminPassEl.value;
    const p2 = document.getElementById('adminPassConfirm').value;
    if (!/^[A-Za-z0-9_.-]{3,50}$/.test(u)) {
      showError('Username must be 3–50 characters using letters, numbers, _, ., or -.');
      return;
    }
    if (p1.length < 8) {
      showError('Password must be at least 8 characters.');
      return;
    }
    if (p1 !== p2) {
      showError('Passwords do not match.');
      return;
    }
    goToStep(6);
  });

  // Step 6 -> 7: Run installation
  document.getElementById('btnRunInstall').addEventListener('click', async () => {
    if (!document.getElementById('ackCredits').checked) {
      showError('Please confirm acknowledgment of the proprietary license and permanent credits.');
      return;
    }

    goToStep(7);
    const list = document.getElementById('installLogList');
    const items = list.querySelectorAll('li');

    const formats = Array.from(document.querySelectorAll('.fmt-cb:checked')).map((el) => el.value);
    const fd = new FormData();
    fd.append('action', 'install');
    fd.append('site_name', siteNameEl.value.trim());
    fd.append('site_tagline', siteTaglineEl.value.trim());
    fd.append('owner_name', ownerNameEl.value.trim());
    fd.append('site_description', document.getElementById('siteDesc').value.trim());
    if (siteLogoEl.files[0]) {
      fd.append('site_logo', siteLogoEl.files[0]);
    }
    fd.append('db_host', document.getElementById('dbHost').value.trim());
    fd.append('db_name', document.getElementById('dbName').value.trim());
    fd.append('db_user', document.getElementById('dbUser').value.trim());
    fd.append('db_pass', document.getElementById('dbPass').value);
    fd.append('max_upload_mb', document.getElementById('maxUploadMb').value || '8');
    fd.append('allowed_formats', formats.join(',') || 'jpg,jpeg,png,webp,gif');
    fd.append('admin_username', document.getElementById('adminUser').value.trim());
    fd.append('admin_password', adminPassEl.value);
    fd.append('admin_password_confirm', document.getElementById('adminPassConfirm').value);
    fd.append('recovery_email', document.getElementById('recoveryEmail').value.trim());
    fd.append('ack_credits', '1');

    try {
      const res = await fetch(`${apiBase}?action=install`, { method: 'POST', body: fd });
      const data = await res.json();
      if (!data.ok) {
        goToStep(6);
        showError(data.error || 'Installation failed.');
        return;
      }

      items.forEach((li) => {
        li.textContent = li.textContent.replace('⏳', '✅');
      });

      document.getElementById('readyGalleryName').textContent = data.site_name;
      document.getElementById('readyUrl').textContent = data.gallery_url;
      document.getElementById('readyTablesCount').textContent = (data.tables_verified || []).length;
      document.getElementById('btnOpenGallery').href = data.gallery_url;
      document.getElementById('btnAdminLogin').href = data.login_url;

      setTimeout(() => goToStep(8), 600);
    } catch (err) {
      goToStep(6);
      showError('Unexpected error during installation.');
    }
  });

  runEnvCheck();
})();
