/**
 * ONLINE GALLERY - Frontend Application Controller
 * Made by Memorable | Developed by AK33Studios
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

(function () {
  const BOOT = window.OG_BOOT || {};
  const BASE = BOOT.baseUrl || '';
  let csrfToken = BOOT.csrfToken || '';

  const state = {
    section: BOOT.initialSection || 'gallery',
    layout: localStorage.getItem('og_layout') || 'masonry',
    sort: 'newest',
    filters: { q: '', topic_id: '', album_id: '', tag: '', collection_id: '', country: '', city: '' },
    photos: [],
    totalPhotos: 0,
    page: 1,
    hasMore: false,
    selectedIds: new Set(),
    bulkMode: false,
    topics: [],
    albums: [],
    tags: [],
    collections: [],
    lightboxIndex: -1,
    lightboxZoom: 1,
    uploadQueue: [],
  };

  function url(path) {
    const clean = path.startsWith('/') ? path : '/' + path;
    return BASE + clean;
  }

  function esc(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function fmtBytes(bytes) {
    const b = Number(bytes || 0);
    if (b < 1024) return `${b} B`;
    if (b < 1048576) return `${(b / 1024).toFixed(1)} KB`;
    if (b < 1073741824) return `${(b / 1048576).toFixed(2)} MB`;
    return `${(b / 1073741824).toFixed(2)} GB`;
  }

  function toast(msg, type = 'info') {
    const stack = document.getElementById('toastStack');
    if (!stack) return;
    const el = document.createElement('div');
    el.className = `og-toast ${type === 'error' ? 'is-error' : (type === 'success' ? 'is-success' : '')}`;
    el.textContent = msg;
    stack.appendChild(el);
    setTimeout(() => el.remove(), 3600);
  }

  async function api(path, opts = {}) {
    const headers = Object.assign({}, opts.headers || {});
    if (opts.json !== undefined) {
      headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(Object.assign({ csrf_token: csrfToken }, opts.json));
    }
    if (csrfToken) {
      headers['X-CSRF-Token'] = csrfToken;
    }
    const res = await fetch(url(path), Object.assign({}, opts, { headers }));
    const data = await res.json().catch(() => ({ ok: false, error: 'Invalid server response' }));
    if (!res.ok || !data.ok) {
      throw new Error(data.error || `Request failed (${res.status})`);
    }
    return data;
  }

  // Opening Cinematic Splash Screen
  function runSplash() {
    const splash = document.getElementById('ogSplash');
    const bar = document.getElementById('ogSplashBar');
    if (!splash) return;
    let pct = 15;
    const timer = setInterval(() => {
      pct = Math.min(100, pct + 28);
      if (bar) bar.style.width = `${pct}%`;
      if (pct >= 100) {
        clearInterval(timer);
        setTimeout(() => splash.classList.add('is-hidden'), 220);
      }
    }, 140);
  }

  // Login Handler
  function initLogin() {
    const form = document.getElementById('loginForm');
    if (!form) return;
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const errBox = document.getElementById('loginError');
      const btn = document.getElementById('btnLoginSubmit');
      errBox.classList.add('hidden');
      btn.disabled = true;
      btn.textContent = 'Signing in...';
      try {
        await api('/api/auth.php?action=login', {
          method: 'POST',
          json: {
            username: document.getElementById('loginUsername').value.trim(),
            password: document.getElementById('loginPassword').value,
          },
        });
        window.location.href = url('/?nosplash=1');
      } catch (err) {
        errBox.textContent = err.message;
        errBox.classList.remove('hidden');
        btn.disabled = false;
        btn.textContent = 'Unlock Private Gallery';
      }
    });
  }

  // Theme Switcher
  function initTheme() {
    const saved = localStorage.getItem('og_theme');
    if (saved === 'light' || saved === 'dark') {
      document.documentElement.setAttribute('data-theme', saved);
    }
    const btn = document.getElementById('btnThemeToggle');
    if (btn) {
      btn.addEventListener('click', () => {
        const cur = document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
        const next = cur === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        localStorage.setItem('og_theme', next);
        toast(`Switched to ${next} theme`);
      });
    }
  }

  // Load shared organize metadata
  async function loadOrganizeMeta() {
    try {
      const data = await api('/api/organize.php?type=all');
      state.topics = data.topics || [];
      state.albums = data.albums || [];
      state.tags = data.tags || [];
      state.collections = data.collections || [];
    } catch (e) {
      // Ignore if partial
    }
  }

  function setActiveNav(section) {
    state.section = section;
    document.querySelectorAll('[data-section]').forEach((btn) => {
      btn.classList.toggle('is-active', btn.dataset.section === section);
    });
    const sidebar = document.getElementById('ogSidebar');
    if (sidebar) sidebar.classList.remove('is-open');
  }

  async function navigate(section, resetFilters = false) {
    if (resetFilters) {
      state.filters = { q: '', topic_id: '', album_id: '', tag: '', collection_id: '', country: '', city: '' };
      const searchEl = document.getElementById('globalSearchInput');
      if (searchEl) searchEl.value = '';
    }
    state.selectedIds.clear();
    renderBulkBar();
    setActiveNav(section);

    const main = document.getElementById('mainContent');
    main.innerHTML = '<p style="color:var(--text-muted);">Loading...</p>';

    try {
      if (section === 'dashboard') await renderDashboard(main);
      else if (['gallery', 'favorites', 'recent', 'trash'].includes(section)) await renderGallerySection(main, section);
      else if (section === 'albums') await renderAlbums(main);
      else if (section === 'topics') await renderTopics(main);
      else if (section === 'tags') await renderTags(main);
      else if (section === 'places') await renderPlaces(main);
      else if (section === 'collections') await renderCollections(main);
      else if (section === 'upload') await renderUploadManager(main);
      else if (section === 'ai') await renderAiSection(main);
      else if (section === 'shares') await renderSharesSection(main);
      else if (section === 'storage') await renderStorageSection(main);
      else if (section === 'security') await renderSecuritySection(main);
      else if (section === 'settings') await renderSettingsSection(main);
    } catch (err) {
      main.innerHTML = `<div class="og-alert og-alert-danger">${esc(err.message)}</div>`;
    }
  }

  // ==================== 1. DASHBOARD ====================
  async function renderDashboard(container) {
    const data = await api('/api/admin.php?action=dashboard');
    const s = data.stats;
    const usedMb = (s.storage_bytes / 1048576).toFixed(2);
    const pct = Math.min(100, Math.round((Number(usedMb) / Math.max(1, s.storage_quota_mb)) * 100));

    container.innerHTML = `
      <div class="og-toolbar">
        <div>
          <h1 style="margin:0; font-size:22px;">Administrator Dashboard</h1>
          <p style="margin:2px 0 0; color:var(--text-secondary); font-size:13.5px;">
            ${esc(BOOT.branding?.site_name || 'ONLINE GALLERY')} · Private Archive Overview
          </p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
          <button class="og-btn og-btn-primary og-btn-sm" id="dashUploadBtn">+ Upload Photos</button>
          <button class="og-btn og-btn-sm" id="dashGalleryBtn">Open Gallery</button>
        </div>
      </div>

      <div class="og-stats-grid">
        <div class="og-stat-card"><div class="og-stat-label">Total Photos</div><div class="og-stat-val">${s.total_photos}</div></div>
        <div class="og-stat-card"><div class="og-stat-label">Albums</div><div class="og-stat-val">${s.total_albums}</div></div>
        <div class="og-stat-card"><div class="og-stat-label">Topics</div><div class="og-stat-val">${s.total_topics}</div></div>
        <div class="og-stat-card"><div class="og-stat-label">Tags</div><div class="og-stat-val">${s.total_tags}</div></div>
        <div class="og-stat-card"><div class="og-stat-label">Storage Usage</div><div class="og-stat-val">${fmtBytes(s.storage_bytes)}</div><div class="og-help">${pct}% of ${s.storage_quota_mb} MB</div></div>
        <div class="og-stat-card"><div class="og-stat-label">Active Shares</div><div class="og-stat-val">${s.active_shares}</div></div>
        <div class="og-stat-card"><div class="og-stat-label">Expired / Revoked</div><div class="og-stat-val">${s.expired_shares}</div></div>
        <div class="og-stat-card"><div class="og-stat-label">Trash Items</div><div class="og-stat-val">${s.trash_photos}</div></div>
      </div>

      <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap:18px;">
        <div class="og-card">
          <h3 style="margin-top:0;">Recent Uploads</h3>
          ${data.recent_uploads.length === 0 ? '<p class="og-help">No photos uploaded yet.</p>' : `
            <div style="display:grid; grid-template-columns: repeat(4, 1fr); gap:8px;">
              ${data.recent_uploads.map((p) => `
                <div style="aspect-ratio:1/1; border-radius:10px; overflow:hidden; background:#101014; cursor:pointer;" data-open-uuid="${esc(p.uuid)}">
                  <img src="${esc(p.thumb_url)}" alt="${esc(p.display_title)}" style="width:100%;height:100%;object-fit:cover;">
                </div>
              `).join('')}
            </div>
          `}
        </div>

        <div class="og-card">
          <h3 style="margin-top:0;">Recent Activity Logs</h3>
          ${data.logs.length === 0 ? '<p class="og-help">No activity logs yet.</p>' : `
            <div style="display:flex; flex-direction:column; gap:8px; max-height:260px; overflow-y:auto;">
              ${data.logs.map((l) => `
                <div style="display:flex; justify-content:space-between; font-size:12.5px; padding:6px 0; border-bottom:1px solid var(--border-subtle);">
                  <span><strong>${esc(l.event_type)}</strong> · ${esc(l.actor)}</span>
                  <span style="color:var(--text-muted);">${esc(l.created_at)}</span>
                </div>
              `).join('')}
            </div>
          `}
        </div>
      </div>

      <div class="og-card" style="margin-top:18px; border-color:var(--border-strong);">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
          <div>
            <strong>${esc(data.credits.product)}</strong> · ${esc(data.credits.collab)}
            <div class="og-help">${esc(data.credits.copyright)}</div>
          </div>
          <span class="og-badge">Verified Attribution</span>
        </div>
      </div>
    `;

    document.getElementById('dashUploadBtn').addEventListener('click', () => navigate('upload'));
    document.getElementById('dashGalleryBtn').addEventListener('click', () => navigate('gallery'));
    container.querySelectorAll('[data-open-uuid]').forEach((el) => {
      el.addEventListener('click', () => openPhotoByUuid(el.dataset.openUuid));
    });
  }

  // ==================== 2. GALLERY / FAVORITES / RECENT / TRASH ====================
  async function renderGallerySection(container, viewMode) {
    await loadOrganizeMeta();
    state.page = 1;
    state.photos = [];

    const titleMap = {
      gallery: 'Photo Gallery',
      favorites: 'Favorite Collection',
      recent: 'Recently Viewed',
      trash: 'Trash Bin',
    };

    const activeFilterBadges = [];
    if (state.filters.topic_id) {
      const t = state.topics.find((x) => String(x.id) === String(state.filters.topic_id));
      if (t) activeFilterBadges.push(`Topic: ${t.name}`);
    }
    if (state.filters.album_id) {
      const a = state.albums.find((x) => String(x.id) === String(state.filters.album_id));
      if (a) activeFilterBadges.push(`Album: ${a.title}`);
    }
    if (state.filters.tag) activeFilterBadges.push(`Tag: #${state.filters.tag}`);
    if (state.filters.country) activeFilterBadges.push(`Place: ${state.filters.city ? state.filters.city + ', ' : ''}${state.filters.country}`);
    if (state.filters.collection_id) activeFilterBadges.push(`Collection #${state.filters.collection_id}`);
    if (state.filters.q) activeFilterBadges.push(`Search: "${state.filters.q}"`);

    container.innerHTML = `
      <div class="og-toolbar">
        <div>
          <h1 style="margin:0; font-size:22px;">${titleMap[viewMode] || 'Gallery'}</h1>
          <div id="galleryCountLine" style="font-size:13px; color:var(--text-secondary); margin-top:2px;">Loading photos...</div>
        </div>
        <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
          ${viewMode !== 'trash' ? `
            <div class="og-pill-group">
              <button class="og-pill-btn ${state.layout === 'masonry' ? 'is-active' : ''}" data-layout="masonry">Masonry</button>
              <button class="og-pill-btn ${state.layout === 'grid' ? 'is-active' : ''}" data-layout="grid">Grid</button>
              <button class="og-pill-btn ${state.layout === 'timeline' ? 'is-active' : ''}" data-layout="timeline">Timeline</button>
            </div>
            <select class="og-select" id="gallerySortSelect" style="width:auto; padding:7px 12px;">
              <option value="newest" ${state.sort === 'newest' ? 'selected' : ''}>Newest First</option>
              <option value="oldest" ${state.sort === 'oldest' ? 'selected' : ''}>Oldest First</option>
              <option value="uploaded" ${state.sort === 'uploaded' ? 'selected' : ''}>Recently Uploaded</option>
              <option value="viewed" ${state.sort === 'viewed' ? 'selected' : ''}>Recently Viewed</option>
              <option value="favorites" ${state.sort === 'favorites' ? 'selected' : ''}>Favorites</option>
            </select>
            <select class="og-select" id="galleryTopicSelect" style="width:auto; padding:7px 12px;">
              <option value="">All Topics</option>
              ${state.topics.map((t) => `<option value="${t.id}" ${String(state.filters.topic_id) === String(t.id) ? 'selected' : ''}>${esc(t.name)} (${t.photo_count})</option>`).join('')}
            </select>
            <button class="og-btn og-btn-sm" id="btnToggleBulk">${state.bulkMode ? 'Done Selecting' : 'Select'}</button>
          ` : `
            <button class="og-btn og-btn-sm og-btn-danger" id="btnEmptyTrash">Empty Trash</button>
          `}
        </div>
      </div>

      ${activeFilterBadges.length ? `
        <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-bottom:14px;">
          ${activeFilterBadges.map((b) => `<span class="og-badge">${esc(b)}</span>`).join('')}
          <button class="og-btn og-btn-sm og-btn-ghost" id="btnClearFilters">Clear Filters ✕</button>
        </div>
      ` : ''}

      <div id="galleryMount"></div>
      <div style="text-align:center; margin-top:22px;">
        <button class="og-btn hidden" id="btnLoadMore">Load More Photos</button>
      </div>
    `;

    container.querySelectorAll('[data-layout]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.layout = btn.dataset.layout;
        localStorage.setItem('og_layout', state.layout);
        container.querySelectorAll('[data-layout]').forEach((b) => b.classList.toggle('is-active', b === btn));
        paintPhotos();
      });
    });

    const sortSel = document.getElementById('gallerySortSelect');
    if (sortSel) {
      sortSel.addEventListener('change', () => {
        state.sort = sortSel.value;
        state.page = 1;
        state.photos = [];
        fetchGalleryPage(viewMode);
      });
    }

    const topicSel = document.getElementById('galleryTopicSelect');
    if (topicSel) {
      topicSel.addEventListener('change', () => {
        state.filters.topic_id = topicSel.value;
        renderGallerySection(container, viewMode);
      });
    }

    const bulkBtn = document.getElementById('btnToggleBulk');
    if (bulkBtn) {
      bulkBtn.addEventListener('click', () => {
        state.bulkMode = !state.bulkMode;
        if (!state.bulkMode) state.selectedIds.clear();
        bulkBtn.textContent = state.bulkMode ? 'Done Selecting' : 'Select';
        renderBulkBar();
        paintPhotos();
      });
    }

    const clearBtn = document.getElementById('btnClearFilters');
    if (clearBtn) {
      clearBtn.addEventListener('click', () => navigate('gallery', true));
    }

    const emptyBtn = document.getElementById('btnEmptyTrash');
    if (emptyBtn) {
      emptyBtn.addEventListener('click', async () => {
        if (!confirm('Permanently delete all photos in Trash? This cannot be undone.')) return;
        await api('/api/photos.php', { method: 'POST', json: { action: 'empty_trash' } });
        toast('Trash emptied', 'success');
        renderGallerySection(container, 'trash');
      });
    }

    document.getElementById('btnLoadMore').addEventListener('click', () => {
      state.page += 1;
      fetchGalleryPage(viewMode, true);
    });

    await fetchGalleryPage(viewMode);
  }

  async function fetchGalleryPage(viewMode, append = false) {
    const params = new URLSearchParams({
      view: viewMode,
      sort: state.sort,
      page: String(state.page),
      limit: '36',
    });
    Object.entries(state.filters).forEach(([k, v]) => {
      if (v) params.set(k, v);
    });
    const data = await api(`/api/photos.php?${params.toString()}`);
    state.totalPhotos = data.total;
    state.hasMore = data.has_more;
    state.photos = append ? state.photos.concat(data.photos) : data.photos;

    const countEl = document.getElementById('galleryCountLine');
    if (countEl) countEl.textContent = `${state.totalPhotos} photo${state.totalPhotos === 1 ? '' : 's'}`;

    const moreBtn = document.getElementById('btnLoadMore');
    if (moreBtn) moreBtn.classList.toggle('hidden', !state.hasMore);

    paintPhotos(viewMode === 'trash');
  }

  function renderPhotoCard(p, index, isTrash = false) {
    const sel = state.selectedIds.has(p.id);
    return `
      <article class="og-photo-card ${sel ? 'is-selected' : ''}" data-photo-idx="${index}" data-photo-id="${p.id}">
        <div class="og-photo-media">
          <img src="${esc(p.thumb_url)}" alt="${esc(p.display_title)}" loading="lazy">
          <div class="og-photo-overlay">
            <div class="og-photo-actions-top">
              <button type="button" class="og-icon-pill" data-action="select" title="Select">${sel ? '✓' : '○'}</button>
              ${!isTrash ? `
                <button type="button" class="og-icon-pill ${p.is_favorite ? 'is-fav' : ''}" data-action="fav" title="Favorite">${p.is_favorite ? '♥' : '♡'}</button>
              ` : `
                <button type="button" class="og-icon-pill" data-action="restore" title="Restore">↺</button>
              `}
            </div>
            <div class="og-photo-title">${esc(p.display_title)}</div>
          </div>
        </div>
      </article>
    `;
  }

  function paintPhotos(isTrash = state.section === 'trash') {
    const mount = document.getElementById('galleryMount');
    if (!mount) return;
    if (state.photos.length === 0) {
      mount.innerHTML = `
        <div class="og-card" style="text-align:center; padding:48px 20px;">
          <h3 style="margin-top:0;">No photos here yet</h3>
          <p style="color:var(--text-secondary); margin-bottom:18px;">Upload private images or adjust your filters.</p>
          ${!isTrash ? '<button class="og-btn og-btn-primary" id="emptyUploadBtn">+ Upload Photos</button>' : ''}
        </div>
      `;
      const ub = document.getElementById('emptyUploadBtn');
      if (ub) ub.addEventListener('click', () => navigate('upload'));
      return;
    }

    if (state.layout === 'timeline' && !isTrash) {
      const groups = {};
      state.photos.forEach((p, idx) => {
        const dt = (p.taken_at || p.created_at || '').slice(0, 7) || 'Undated';
        if (!groups[dt]) groups[dt] = [];
        groups[dt].push({ p, idx });
      });
      mount.innerHTML = Object.entries(groups).map(([month, list]) => `
        <section class="og-timeline-group">
          <h3 class="og-timeline-heading">${esc(month)}</h3>
          <div class="og-gallery-grid">
            ${list.map(({ p, idx }) => renderPhotoCard(p, idx, isTrash)).join('')}
          </div>
        </section>
      `).join('');
    } else {
      const cls = state.layout === 'grid' || isTrash ? 'og-gallery-grid' : 'og-gallery-masonry';
      mount.innerHTML = `<div class="${cls}">${state.photos.map((p, idx) => renderPhotoCard(p, idx, isTrash)).join('')}</div>`;
    }

    mount.querySelectorAll('.og-photo-card').forEach((card) => {
      const idx = Number(card.dataset.photoIdx);
      const id = Number(card.dataset.photoId);
      card.addEventListener('click', async (e) => {
        const actBtn = e.target.closest('[data-action]');
        if (actBtn) {
          e.stopPropagation();
          const act = actBtn.dataset.action;
          if (act === 'select') {
            toggleSelectPhoto(id);
          } else if (act === 'fav') {
            const res = await api('/api/photos.php', { method: 'POST', json: { action: 'toggle_favorite', id } });
            state.photos[idx].is_favorite = res.is_favorite;
            paintPhotos(isTrash);
          } else if (act === 'restore') {
            await api('/api/photos.php', { method: 'POST', json: { action: 'restore', id } });
            toast('Photo restored', 'success');
            renderGallerySection(document.getElementById('mainContent'), 'trash');
          }
          return;
        }
        if (state.bulkMode) {
          toggleSelectPhoto(id);
        } else {
          openLightbox(idx);
        }
      });
    });
  }

  function toggleSelectPhoto(id) {
    if (state.selectedIds.has(id)) state.selectedIds.delete(id);
    else state.selectedIds.add(id);
    renderBulkBar();
    paintPhotos();
  }

  function renderBulkBar() {
    const bar = document.getElementById('bulkBar');
    if (!bar) return;
    const count = state.selectedIds.size;
    if (count === 0) {
      bar.classList.add('hidden');
      bar.innerHTML = '';
      return;
    }
    bar.classList.remove('hidden');
    const isTrash = state.section === 'trash';
    bar.innerHTML = `
      <span class="og-badge">${count} selected</span>
      ${!isTrash ? `
        <button class="og-btn og-btn-sm" data-bulk="favorite">♥ Favorite</button>
        <button class="og-btn og-btn-sm" data-bulk="topic">🗂️ Topic</button>
        <button class="og-btn og-btn-sm" data-bulk="album">📚 Album</button>
        <button class="og-btn og-btn-sm" data-bulk="tags">🏷️ Tag</button>
        <button class="og-btn og-btn-sm og-btn-danger" data-bulk="soft_delete">🗑️ Trash</button>
      ` : `
        <button class="og-btn og-btn-sm" data-bulk="restore">↺ Restore</button>
        <button class="og-btn og-btn-sm og-btn-danger" data-bulk="permanent_delete">Delete Permanently</button>
      `}
      <button class="og-btn og-btn-sm og-btn-ghost" id="btnClearBulk">✕</button>
    `;

    document.getElementById('btnClearBulk').addEventListener('click', () => {
      state.selectedIds.clear();
      renderBulkBar();
      paintPhotos();
    });

    bar.querySelectorAll('[data-bulk]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const ids = Array.from(state.selectedIds);
        const op = btn.dataset.bulk;
        if (op === 'favorite' || op === 'soft_delete' || op === 'restore' || op === 'permanent_delete') {
          if (op === 'permanent_delete' && !confirm(`Permanently delete ${ids.length} photo(s)?`)) return;
          await api('/api/photos.php', { method: 'POST', json: { action: 'bulk_action', op, ids } });
          toast('Bulk update complete', 'success');
          state.selectedIds.clear();
          renderBulkBar();
          renderGallerySection(document.getElementById('mainContent'), state.section);
        } else if (op === 'topic') {
          const tid = prompt('Enter Topic ID:\n' + state.topics.map((t) => `${t.id}: ${t.name}`).join('\n'));
          if (!tid) return;
          await api('/api/photos.php', { method: 'POST', json: { action: 'bulk_action', op: 'assign_topic', ids, topic_id: Number(tid) } });
          toast('Topic assigned', 'success');
        } else if (op === 'album') {
          const aid = prompt('Enter Album ID:\n' + state.albums.map((a) => `${a.id}: ${a.title}`).join('\n'));
          if (!aid) return;
          await api('/api/photos.php', { method: 'POST', json: { action: 'bulk_action', op: 'assign_album', ids, album_id: Number(aid) } });
          toast('Added to album', 'success');
        } else if (op === 'tags') {
          const raw = prompt('Enter comma-separated tags to add:');
          if (!raw) return;
          await api('/api/photos.php', { method: 'POST', json: { action: 'bulk_action', op: 'add_tags', ids, tags: raw.split(',') } });
          toast('Tags added', 'success');
        }
      });
    });
  }

  // ==================== FULLSCREEN LIGHTBOX ====================
  async function openPhotoByUuid(uuid) {
    const res = await api(`/api/photos.php?action=get&id=${encodeURIComponent(uuid)}&track_view=1`);
    state.photos = [res.photo];
    openLightbox(0, false);
  }

  function openLightbox(index, trackView = true) {
    if (index < 0 || index >= state.photos.length) return;
    state.lightboxIndex = index;
    state.lightboxZoom = 1;
    const p = state.photos[index];

    if (trackView) {
      api(`/api/photos.php?action=get&id=${p.id}&track_view=1`).catch(() => {});
    }

    const root = document.getElementById('lightboxRoot');
    root.innerHTML = `
      <div class="og-lightbox" id="ogLightbox">
        <div class="og-lightbox-stage" id="lbStage">
          <div class="og-lb-topbar">
            <div style="font-size:14px; font-weight:600;">${esc(p.display_title)}</div>
            <div style="display:flex; gap:6px; flex-wrap:wrap;">
              <button class="og-btn og-btn-sm" id="lbZoomOut">−</button>
              <button class="og-btn og-btn-sm" id="lbZoomIn">+</button>
              <button class="og-btn og-btn-sm" id="lbFav">${p.is_favorite ? '♥ Favorited' : '♡ Favorite'}</button>
              <button class="og-btn og-btn-sm" id="lbShare">🔗 Share</button>
              <a class="og-btn og-btn-sm" href="${esc(p.download_url)}">⬇ Original</a>
              <button class="og-btn og-btn-sm" id="lbClose">✕</button>
            </div>
          </div>
          ${state.photos.length > 1 ? '<button class="og-lb-nav og-lb-prev" id="lbPrev">‹</button><button class="og-lb-nav og-lb-next" id="lbNext">›</button>' : ''}
          <img id="lbImage" src="${esc(p.preview_url)}" alt="${esc(p.display_title)}">
        </div>

        <aside class="og-lightbox-panel">
          <h3 style="margin-top:0;">Photo Details</h3>
          <div style="font-size:12.5px; color:var(--text-secondary); margin-bottom:14px; line-height:1.7;">
            <div><strong>Original File:</strong> ${esc(p.original_filename)}</div>
            <div><strong>Dimensions:</strong> ${p.width} × ${p.height} px</div>
            <div><strong>File Size:</strong> ${fmtBytes(p.file_size)}</div>
            <div><strong>Uploaded:</strong> ${esc(p.created_at)}</div>
            ${p.taken_at ? `<div><strong>Taken:</strong> ${esc(p.taken_at)}</div>` : ''}
            ${p.camera_model ? `<div><strong>Camera:</strong> ${esc((p.camera_make || '') + ' ' + p.camera_model)}</div>` : ''}
            ${p.exif ? `<div><strong>EXIF:</strong> ${esc(Object.entries(p.exif).map(([k, v]) => `${k}: ${v}`).join(' · '))}</div>` : ''}
            ${p.gps_lat !== null ? `<div><strong>GPS:</strong> ${p.gps_lat}, ${p.gps_lng}</div>` : ''}
          </div>

          <div class="og-field">
            <label class="og-label">Title</label>
            <input class="og-input" id="metaTitle" value="${esc(p.display_title)}">
          </div>
          <div class="og-field">
            <label class="og-label">Topic</label>
            <select class="og-select" id="metaTopic">
              <option value="">None</option>
              ${state.topics.map((t) => `<option value="${t.id}" ${Number(p.topic_id) === Number(t.id) ? 'selected' : ''}>${esc(t.name)}</option>`).join('')}
            </select>
          </div>
          <div class="og-field">
            <label class="og-label">Tags (comma-separated)</label>
            <input class="og-input" id="metaTags" value="${esc((p.tags || []).map((t) => t.name).join(', '))}">
          </div>
          <div class="og-field">
            <label class="og-label">Location (Country / City / Label)</label>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px; margin-bottom:6px;">
              <input class="og-input" id="metaCountry" placeholder="Country" value="${esc(p.location_country || '')}">
              <input class="og-input" id="metaCity" placeholder="City" value="${esc(p.location_city || '')}">
            </div>
            <input class="og-input" id="metaPlaceLabel" placeholder="Place label" value="${esc(p.location_label || '')}">
          </div>
          <div class="og-field">
            <label class="og-label">Notes</label>
            <textarea class="og-textarea" id="metaNotes" rows="2">${esc(p.notes || '')}</textarea>
          </div>

          <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:14px;">
            <button class="og-btn og-btn-primary og-btn-sm" id="btnSaveMeta">Save Metadata</button>
            <button class="og-btn og-btn-sm" id="btnAiAnalyze">🤖 AI Detect</button>
            <button class="og-btn og-btn-sm og-btn-danger" id="btnTrashPhoto">🗑️ Trash</button>
          </div>

          ${p.ai_caption ? `
            <div class="og-alert og-alert-info" style="font-size:12.5px;">
              <strong>AI Caption:</strong> ${esc(p.ai_caption)}<br>
              ${(p.ai_categories || []).length ? `<strong>Categories:</strong> ${esc(p.ai_categories.join(', '))}<br>` : ''}
              ${(p.ai_objects || []).length ? `<strong>Objects:</strong> ${esc(p.ai_objects.join(', '))}` : ''}
            </div>
          ` : ''}
        </aside>
      </div>
    `;

    const img = document.getElementById('lbImage');
    const applyZoom = () => {
      img.style.transform = `scale(${state.lightboxZoom})`;
      img.style.cursor = state.lightboxZoom > 1 ? 'zoom-out' : 'zoom-in';
    };

    document.getElementById('lbZoomIn').addEventListener('click', () => {
      state.lightboxZoom = Math.min(3.5, state.lightboxZoom + 0.5);
      applyZoom();
    });
    document.getElementById('lbZoomOut').addEventListener('click', () => {
      state.lightboxZoom = Math.max(1, state.lightboxZoom - 0.5);
      applyZoom();
    });
    img.addEventListener('click', () => {
      state.lightboxZoom = state.lightboxZoom > 1 ? 1 : 2;
      applyZoom();
    });

    document.getElementById('lbClose').addEventListener('click', closeLightbox);
    const prevBtn = document.getElementById('lbPrev');
    const nextBtn = document.getElementById('lbNext');
    if (prevBtn) prevBtn.addEventListener('click', () => openLightbox((index - 1 + state.photos.length) % state.photos.length));
    if (nextBtn) nextBtn.addEventListener('click', () => openLightbox((index + 1) % state.photos.length));

    // Touch swipe navigation on mobile
    let touchStartX = 0;
    const stage = document.getElementById('lbStage');
    stage.addEventListener('touchstart', (e) => { touchStartX = e.changedTouches[0].screenX; }, { passive: true });
    stage.addEventListener('touchend', (e) => {
      const dx = e.changedTouches[0].screenX - touchStartX;
      if (Math.abs(dx) > 48 && state.photos.length > 1) {
        if (dx < 0) openLightbox((index + 1) % state.photos.length);
        else openLightbox((index - 1 + state.photos.length) % state.photos.length);
      }
    }, { passive: true });

    document.getElementById('lbFav').addEventListener('click', async () => {
      const res = await api('/api/photos.php', { method: 'POST', json: { action: 'toggle_favorite', id: p.id } });
      p.is_favorite = res.is_favorite;
      document.getElementById('lbFav').textContent = p.is_favorite ? '♥ Favorited' : '♡ Favorite';
      paintPhotos();
    });

    document.getElementById('lbShare').addEventListener('click', () => openShareModal('photo', p.id, p.display_title));

    document.getElementById('btnSaveMeta').addEventListener('click', async () => {
      await api('/api/photos.php', {
        method: 'POST',
        json: {
          action: 'update_meta',
          id: p.id,
          display_title: document.getElementById('metaTitle').value.trim(),
          topic_id: document.getElementById('metaTopic').value || null,
          tags: document.getElementById('metaTags').value.split(','),
          location_country: document.getElementById('metaCountry').value.trim(),
          location_city: document.getElementById('metaCity').value.trim(),
          location_label: document.getElementById('metaPlaceLabel').value.trim(),
          notes: document.getElementById('metaNotes').value,
        },
      });
      toast('Metadata saved', 'success');
      const updated = await api(`/api/photos.php?action=get&id=${p.id}`);
      state.photos[index] = updated.photo;
      openLightbox(index, false);
    });

    document.getElementById('btnAiAnalyze').addEventListener('click', async () => {
      const btn = document.getElementById('btnAiAnalyze');
      btn.disabled = true;
      btn.textContent = 'Analyzing...';
      try {
        await api('/api/ai.php', { method: 'POST', json: { action: 'analyze', photo_id: p.id } });
        toast('AI detection complete', 'success');
        const updated = await api(`/api/photos.php?action=get&id=${p.id}`);
        state.photos[index] = updated.photo;
        openLightbox(index, false);
      } catch (err) {
        toast(err.message, 'error');
        btn.disabled = false;
        btn.textContent = '🤖 AI Detect';
      }
    });

    document.getElementById('btnTrashPhoto').addEventListener('click', async () => {
      await api('/api/photos.php', { method: 'POST', json: { action: 'soft_delete', id: p.id } });
      toast('Moved to Trash', 'success');
      closeLightbox();
      renderGallerySection(document.getElementById('mainContent'), state.section);
    });
  }

  function closeLightbox() {
    state.lightboxIndex = -1;
    const root = document.getElementById('lightboxRoot');
    if (root) root.innerHTML = '';
  }

  document.addEventListener('keydown', (e) => {
    if (state.lightboxIndex < 0) return;
    if (e.key === 'Escape') closeLightbox();
    else if (e.key === 'ArrowRight' && state.photos.length > 1) openLightbox((state.lightboxIndex + 1) % state.photos.length);
    else if (e.key === 'ArrowLeft' && state.photos.length > 1) openLightbox((state.lightboxIndex - 1 + state.photos.length) % state.photos.length);
  });

  // ==================== 3. ALBUMS ====================
  async function renderAlbums(container) {
    await loadOrganizeMeta();
    container.innerHTML = `
      <div class="og-toolbar">
        <h1 style="margin:0; font-size:22px;">Albums</h1>
        <button class="og-btn og-btn-primary og-btn-sm" id="btnNewAlbum">+ Create Album</button>
      </div>
      ${state.albums.length === 0 ? '<div class="og-card"><p class="og-help">No albums created yet.</p></div>' : `
        <div class="og-albums-grid">
          ${state.albums.map((a) => `
            <div class="og-album-card" data-album-id="${a.id}">
              <div class="og-album-cover">
                ${a.cover_url ? `<img src="${esc(a.cover_url)}" alt="${esc(a.title)}">` : '<span>No Cover</span>'}
              </div>
              <div class="og-album-body">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                  <strong>${esc(a.title)}</strong>
                  <span class="og-badge">${a.photo_count} photos</span>
                </div>
                ${a.description ? `<p class="og-help" style="margin:6px 0 10px;">${esc(a.description)}</p>` : '<div style="height:10px;"></div>'}
                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                  <button class="og-btn og-btn-sm" data-alb-open="${a.id}">Open</button>
                  <button class="og-btn og-btn-sm" data-alb-share="${a.id}" data-alb-title="${esc(a.title)}">🔗 Share</button>
                  <button class="og-btn og-btn-sm" data-alb-rename="${a.id}" data-alb-title="${esc(a.title)}">Rename</button>
                  <button class="og-btn og-btn-sm og-btn-danger" data-alb-del="${a.id}">Delete</button>
                </div>
              </div>
            </div>
          `).join('')}
        </div>
      `}
    `;

    document.getElementById('btnNewAlbum').addEventListener('click', async () => {
      const title = prompt('Album Title:');
      if (!title) return;
      const description = prompt('Album Description (optional):') || '';
      await api('/api/organize.php', { method: 'POST', json: { action: 'create_album', title, description } });
      toast('Album created', 'success');
      renderAlbums(container);
    });

    container.querySelectorAll('[data-alb-open]').forEach((b) => {
      b.addEventListener('click', (e) => {
        e.stopPropagation();
        state.filters = { q: '', topic_id: '', album_id: b.dataset.albOpen, tag: '', collection_id: '', country: '', city: '' };
        navigate('gallery');
      });
    });

    container.querySelectorAll('[data-alb-share]').forEach((b) => {
      b.addEventListener('click', (e) => {
        e.stopPropagation();
        openShareModal('album', Number(b.dataset.albShare), b.dataset.albTitle);
      });
    });

    container.querySelectorAll('[data-alb-rename]').forEach((b) => {
      b.addEventListener('click', async (e) => {
        e.stopPropagation();
        const title = prompt('New album title:', b.dataset.albTitle);
        if (!title) return;
        await api('/api/organize.php', { method: 'POST', json: { action: 'update_album', id: Number(b.dataset.albRename), title } });
        toast('Album updated', 'success');
        renderAlbums(container);
      });
    });

    container.querySelectorAll('[data-alb-del]').forEach((b) => {
      b.addEventListener('click', async (e) => {
        e.stopPropagation();
        if (!confirm('Delete this album? Photos inside remain safe in your gallery.')) return;
        await api('/api/organize.php', { method: 'POST', json: { action: 'delete_album', id: Number(b.dataset.albDel) } });
        toast('Album deleted', 'success');
        renderAlbums(container);
      });
    });
  }

  // ==================== 4. TOPICS ====================
  async function renderTopics(container) {
    await loadOrganizeMeta();
    container.innerHTML = `
      <div class="og-toolbar">
        <h1 style="margin:0; font-size:22px;">Topics</h1>
        <button class="og-btn og-btn-primary og-btn-sm" id="btnAddTopic">+ Create Topic</button>
      </div>
      <div class="og-card">
        <div class="og-table-wrap">
          <table class="og-table">
            <thead><tr><th>Topic</th><th>Photos</th><th>Actions</th></tr></thead>
            <tbody>
              ${state.topics.map((t) => `
                <tr>
                  <td><button class="og-btn og-btn-sm og-btn-ghost" data-filter-topic="${t.id}"><strong>${esc(t.name)}</strong></button></td>
                  <td><span class="og-badge">${t.photo_count}</span></td>
                  <td>
                    <button class="og-btn og-btn-sm" data-rename-topic="${t.id}" data-name="${esc(t.name)}">Rename</button>
                    <button class="og-btn og-btn-sm og-btn-danger" data-del-topic="${t.id}">Delete</button>
                  </td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    `;

    document.getElementById('btnAddTopic').addEventListener('click', async () => {
      const name = prompt('New Topic Name:');
      if (!name) return;
      await api('/api/organize.php', { method: 'POST', json: { action: 'create_topic', name } });
      toast('Topic created', 'success');
      renderTopics(container);
    });

    container.querySelectorAll('[data-filter-topic]').forEach((b) => {
      b.addEventListener('click', () => {
        state.filters = { q: '', topic_id: b.dataset.filterTopic, album_id: '', tag: '', collection_id: '', country: '', city: '' };
        navigate('gallery');
      });
    });

    container.querySelectorAll('[data-rename-topic]').forEach((b) => {
      b.addEventListener('click', async () => {
        const name = prompt('Rename Topic:', b.dataset.name);
        if (!name) return;
        await api('/api/organize.php', { method: 'POST', json: { action: 'rename_topic', id: Number(b.dataset.renameTopic), name } });
        toast('Topic renamed', 'success');
        renderTopics(container);
      });
    });

    container.querySelectorAll('[data-del-topic]').forEach((b) => {
      b.addEventListener('click', async () => {
        if (!confirm('Delete this topic? Photos will remain uncategorized.')) return;
        await api('/api/organize.php', { method: 'POST', json: { action: 'delete_topic', id: Number(b.dataset.delTopic) } });
        toast('Topic deleted', 'success');
        renderTopics(container);
      });
    });
  }

  // ==================== 5. TAGS ====================
  async function renderTags(container) {
    await loadOrganizeMeta();
    container.innerHTML = `
      <div class="og-toolbar">
        <h1 style="margin:0; font-size:22px;">Tags &amp; Popular Keywords</h1>
        <input class="og-input" id="tagSearchBox" placeholder="Search tags..." style="max-width:240px;">
      </div>
      <div class="og-card" id="tagsListCard">
        ${state.tags.length === 0 ? '<p class="og-help">No tags created yet.</p>' : `
          <div style="display:flex; flex-wrap:wrap; gap:10px;">
            ${state.tags.map((t) => `
              <div class="og-badge" data-tag-item="${esc(t.name)}" style="padding:7px 12px; gap:8px;">
                <button type="button" style="background:none;border:none;color:inherit;cursor:pointer;font-weight:600;" data-filter-tag="${esc(t.slug)}">#${esc(t.name)} (${t.photo_count})</button>
                <button type="button" style="background:none;border:none;color:var(--text-muted);cursor:pointer;" data-rename-tag="${t.id}" data-name="${esc(t.name)}">✎</button>
                <button type="button" style="background:none;border:none;color:#f87171;cursor:pointer;" data-del-tag="${t.id}">✕</button>
              </div>
            `).join('')}
          </div>
        `}
      </div>
    `;

    const search = document.getElementById('tagSearchBox');
    search.addEventListener('input', () => {
      const q = search.value.trim().toLowerCase();
      container.querySelectorAll('[data-tag-item]').forEach((el) => {
        el.classList.toggle('hidden', !el.dataset.tagItem.toLowerCase().includes(q));
      });
    });

    container.querySelectorAll('[data-filter-tag]').forEach((b) => {
      b.addEventListener('click', () => {
        state.filters = { q: '', topic_id: '', album_id: '', tag: b.dataset.filterTag, collection_id: '', country: '', city: '' };
        navigate('gallery');
      });
    });

    container.querySelectorAll('[data-rename-tag]').forEach((b) => {
      b.addEventListener('click', async () => {
        const name = prompt('Rename Tag:', b.dataset.name);
        if (!name) return;
        await api('/api/organize.php', { method: 'POST', json: { action: 'rename_tag', id: Number(b.dataset.renameTag), name } });
        toast('Tag renamed', 'success');
        renderTags(container);
      });
    });

    container.querySelectorAll('[data-del-tag]').forEach((b) => {
      b.addEventListener('click', async () => {
        if (!confirm('Delete this tag?')) return;
        await api('/api/organize.php', { method: 'POST', json: { action: 'delete_tag', id: Number(b.dataset.delTag) } });
        toast('Tag deleted', 'success');
        renderTags(container);
      });
    });
  }

  // ==================== 6. PLACES ====================
  async function renderPlaces(container) {
    const res = await api('/api/organize.php?type=places');
    const places = res.places || [];
    container.innerHTML = `
      <div class="og-toolbar">
        <div>
          <h1 style="margin:0; font-size:22px;">Places &amp; GPS Locations</h1>
          <p class="og-help" style="margin:2px 0 0;">Extracted from EXIF GPS when available or assigned manually. Public shares hide exact GPS coordinates by default.</p>
        </div>
        <input class="og-input" id="placeSearch" placeholder="Filter places..." style="max-width:240px;">
      </div>
      ${places.length === 0 ? '<div class="og-card"><p class="og-help">No photos have GPS or manual location data yet. Open any photo to assign Country, City, or Place Label.</p></div>' : `
        <div class="og-albums-grid" id="placesGrid">
          ${places.map((pl) => `
            <div class="og-album-card" data-place-card="${esc((pl.country + ' ' + pl.city + ' ' + pl.label).toLowerCase())}" data-country="${esc(pl.country)}" data-city="${esc(pl.city)}">
              <div class="og-album-cover">
                ${pl.sample_thumb_url ? `<img src="${esc(pl.sample_thumb_url)}" alt="">` : '<span>📍</span>'}
              </div>
              <div class="og-album-body">
                <strong>${esc(pl.label || pl.city || pl.country)}</strong>
                <div class="og-help">${esc([pl.city, pl.state, pl.country].filter(Boolean).join(', '))}</div>
                <div style="margin-top:8px;"><span class="og-badge">${pl.photo_count} photos</span></div>
              </div>
            </div>
          `).join('')}
        </div>
      `}
    `;

    const ps = document.getElementById('placeSearch');
    if (ps) {
      ps.addEventListener('input', () => {
        const q = ps.value.trim().toLowerCase();
        container.querySelectorAll('[data-place-card]').forEach((c) => {
          c.classList.toggle('hidden', !c.dataset.placeCard.includes(q));
        });
      });
    }

    container.querySelectorAll('[data-place-card]').forEach((c) => {
      c.addEventListener('click', () => {
        state.filters = { q: '', topic_id: '', album_id: '', tag: '', collection_id: '', country: c.dataset.country === 'Unspecified Country' ? '' : c.dataset.country, city: c.dataset.city };
        navigate('gallery');
      });
    });
  }

  // ==================== COLLECTIONS ====================
  async function renderCollections(container) {
    await loadOrganizeMeta();
    container.innerHTML = `
      <div class="og-toolbar">
        <h1 style="margin:0; font-size:22px;">Custom Collections</h1>
        <button class="og-btn og-btn-primary og-btn-sm" id="btnNewCol">+ Create Collection</button>
      </div>
      <div class="og-card">
        ${state.collections.length === 0 ? '<p class="og-help">No custom collections yet.</p>' : `
          <div style="display:flex; flex-direction:column; gap:10px;">
            ${state.collections.map((c) => `
              <div style="display:flex; justify-content:space-between; align-items:center; padding:10px 14px; border:1px solid var(--border-subtle); border-radius:10px;">
                <div><strong>${esc(c.name)}</strong> <span class="og-badge">${c.photo_count}</span></div>
                <button class="og-btn og-btn-sm og-btn-danger" data-del-col="${c.id}">Delete</button>
              </div>
            `).join('')}
          </div>
        `}
      </div>
    `;
    document.getElementById('btnNewCol').addEventListener('click', async () => {
      const name = prompt('Collection name:');
      if (!name) return;
      await api('/api/organize.php', { method: 'POST', json: { action: 'create_collection', name } });
      renderCollections(container);
    });
    container.querySelectorAll('[data-del-col]').forEach((b) => {
      b.addEventListener('click', async () => {
        await api('/api/organize.php', { method: 'POST', json: { action: 'delete_collection', id: Number(b.dataset.delCol) } });
        renderCollections(container);
      });
    });
  }

  // ==================== 9. UPLOAD MANAGER ====================
  async function renderUploadManager(container) {
    await loadOrganizeMeta();
    container.innerHTML = `
      <div class="og-toolbar">
        <div>
          <h1 style="margin:0; font-size:22px;">Upload Photos</h1>
          <p class="og-help" style="margin:2px 0 0;">Allowed: JPG, JPEG, PNG, WEBP, GIF · Conservative default limit: 8 MB per photo (InfinityFree friendly).</p>
        </div>
      </div>

      <div class="og-card" style="margin-bottom:18px;">
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:12px; margin-bottom:14px;">
          <div class="og-field" style="margin:0;">
            <label class="og-label">Assign Topic</label>
            <select class="og-select" id="upTopic">
              <option value="">None</option>
              ${state.topics.map((t) => `<option value="${t.id}">${esc(t.name)}</option>`).join('')}
            </select>
          </div>
          <div class="og-field" style="margin:0;">
            <label class="og-label">Add to Album</label>
            <select class="og-select" id="upAlbum">
              <option value="">None</option>
              ${state.albums.map((a) => `<option value="${a.id}">${esc(a.title)}</option>`).join('')}
            </select>
          </div>
          <div class="og-field" style="margin:0;">
            <label class="og-label">Tags (comma-separated)</label>
            <input class="og-input" id="upTags" placeholder="e.g., family, 2026, sunset">
          </div>
          <div class="og-field" style="margin:0;">
            <label class="og-label">Custom Filename (single/prefix)</label>
            <input class="og-input" id="upCustomName" placeholder="Optional display title">
          </div>
        </div>
        <label style="display:inline-flex; align-items:center; gap:8px; font-size:13px; margin-bottom:14px; cursor:pointer;">
          <input type="checkbox" id="upAllowDup"> Allow duplicates if SHA-256 hash already exists
        </label>

        <div class="og-dropzone" id="uploadDropzone">
          <div style="font-size:30px; margin-bottom:8px;">📸</div>
          <strong>Drag &amp; drop photos here, or click to select</strong>
          <p class="og-help" style="margin:6px 0 0;">Originals are stored privately with randomized filenames and SHA-256 duplicate protection.</p>
          <input type="file" id="uploadFileInput" multiple accept=".jpg,.jpeg,.png,.webp,.gif,image/jpeg,image/png,image/webp,image/gif" class="hidden">
        </div>

        <div id="uploadQueueList"></div>
      </div>
    `;

    const dz = document.getElementById('uploadDropzone');
    const fi = document.getElementById('uploadFileInput');
    dz.addEventListener('click', () => fi.click());
    dz.addEventListener('dragover', (e) => { e.preventDefault(); dz.classList.add('is-dragover'); });
    dz.addEventListener('dragleave', () => dz.classList.remove('is-dragover'));
    dz.addEventListener('drop', (e) => {
      e.preventDefault();
      dz.classList.remove('is-dragover');
      enqueueFiles(Array.from(e.dataTransfer.files || []));
    });
    fi.addEventListener('change', () => {
      enqueueFiles(Array.from(fi.files || []));
      fi.value = '';
    });
  }

  async function computeSha256(file) {
    if (!window.crypto || !window.crypto.subtle) return null;
    const buf = await file.arrayBuffer();
    const hashBuf = await crypto.subtle.digest('SHA-256', buf);
    return Array.from(new Uint8Array(hashBuf)).map((b) => b.toString(16).padStart(2, '0')).join('');
  }

  async function enqueueFiles(files) {
    const queueList = document.getElementById('uploadQueueList');
    if (!queueList || files.length === 0) return;

    for (const file of files) {
      const row = document.createElement('div');
      row.className = 'og-queue-item';
      const thumbUrl = URL.createObjectURL(file);
      row.innerHTML = `
        <img class="og-queue-thumb" src="${thumbUrl}" alt="">
        <div>
          <div style="display:flex; justify-content:space-between; font-size:13px;">
            <strong>${esc(file.name)}</strong>
            <span class="up-status" style="color:var(--text-secondary);">Checking...</span>
          </div>
          <div class="og-progress-track"><div class="og-progress-fill"></div></div>
        </div>
        <button class="og-btn og-btn-sm og-btn-danger up-cancel">Cancel</button>
      `;
      queueList.appendChild(row);

      const statusEl = row.querySelector('.up-status');
      const barEl = row.querySelector('.og-progress-fill');
      const cancelBtn = row.querySelector('.up-cancel');
      const allowDup = document.getElementById('upAllowDup').checked;

      // Client-side duplicate check before transferring file
      if (!allowDup) {
        const sha = await computeSha256(file).catch(() => null);
        if (sha) {
          try {
            const dupRes = await api(`/api/upload.php?action=check_hash&sha256=${sha}`);
            if (dupRes.duplicate) {
              statusEl.textContent = `Duplicate of "${dupRes.existing.display_title}" (skipped)`;
              statusEl.style.color = '#fbbf24';
              cancelBtn.textContent = 'Upload Anyway';
              cancelBtn.classList.remove('og-btn-danger');
              cancelBtn.addEventListener('click', () => startXhrUpload(file, row, true), { once: true });
              continue;
            }
          } catch (e) {}
        }
      }

      startXhrUpload(file, row, allowDup);
    }
  }

  function startXhrUpload(file, row, allowDup) {
    const statusEl = row.querySelector('.up-status');
    const barEl = row.querySelector('.og-progress-fill');
    const cancelBtn = row.querySelector('.up-cancel');
    statusEl.textContent = 'Uploading 0%';
    statusEl.style.color = 'var(--text-secondary)';
    cancelBtn.textContent = 'Cancel';

    const fd = new FormData();
    fd.append('csrf_token', csrfToken);
    fd.append('photo', file);
    fd.append('topic_id', document.getElementById('upTopic').value);
    fd.append('album_id', document.getElementById('upAlbum').value);
    fd.append('tags', document.getElementById('upTags').value);
    fd.append('custom_filename', document.getElementById('upCustomName').value);
    fd.append('allow_duplicate', allowDup ? '1' : '0');

    const xhr = new XMLHttpRequest();
    xhr.open('POST', url('/api/upload.php'));
    xhr.setRequestHeader('X-CSRF-Token', csrfToken);

    xhr.upload.onprogress = (e) => {
      if (e.lengthComputable) {
        const pct = Math.round((e.loaded / e.total) * 100);
        barEl.style.width = `${pct}%`;
        statusEl.textContent = `Uploading ${pct}%`;
      }
    };

    xhr.onload = () => {
      let data = {};
      try { data = JSON.parse(xhr.responseText); } catch (e) {}
      if (xhr.status >= 200 && xhr.status < 300 && data.ok) {
        barEl.style.width = '100%';
        barEl.style.background = '#22c55e';
        statusEl.textContent = 'Uploaded ✓';
        statusEl.style.color = '#4ade80';
        cancelBtn.remove();
        toast(`Uploaded ${file.name}`, 'success');
      } else {
        statusEl.textContent = data.error || `Failed (${xhr.status})`;
        statusEl.style.color = '#f87171';
        cancelBtn.remove();
      }
    };

    xhr.onerror = () => {
      statusEl.textContent = 'Network error';
      statusEl.style.color = '#f87171';
    };

    cancelBtn.onclick = () => {
      xhr.abort();
      statusEl.textContent = 'Cancelled';
      cancelBtn.remove();
    };

    xhr.send(fd);
  }

  // ==================== 8. AI DETECTION ====================
  async function renderAiSection(container) {
    const res = await api('/api/ai.php');
    const ai = res.ai;
    container.innerHTML = `
      <div class="og-toolbar"><h1 style="margin:0; font-size:22px;">AI Image Detection Settings</h1></div>
      <div class="og-alert og-alert-warning">
        <strong>Privacy Notice:</strong> Private photos are NEVER sent to any external AI provider unless you explicitly enable AI detection below and save your own API key server-side. When disabled or unconfigured, ONLINE GALLERY provides full manual tagging, notes, and topic categorization without faking AI results.
      </div>
      <div class="og-card">
        <div class="og-field">
          <label style="display:flex; align-items:center; gap:10px; cursor:pointer;">
            <input type="checkbox" id="aiEnabled" ${ai.enabled ? 'checked' : ''}>
            <strong>Enable External AI Vision Detection (Explicit Administrator Opt-In)</strong>
          </label>
        </div>
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:14px;">
          <div class="og-field">
            <label class="og-label">AI Provider</label>
            <select class="og-select" id="aiProvider">
              <option value="none" ${ai.provider === 'none' ? 'selected' : ''}>None (Disabled)</option>
              <option value="openai" ${ai.provider === 'openai' ? 'selected' : ''}>OpenAI Vision</option>
              <option value="gemini" ${ai.provider === 'gemini' ? 'selected' : ''}>Google Gemini Vision</option>
              <option value="custom" ${ai.provider === 'custom' ? 'selected' : ''}>Custom OpenAI-Compatible Endpoint</option>
            </select>
          </div>
          <div class="og-field">
            <label class="og-label">Model Name</label>
            <input class="og-input" id="aiModel" value="${esc(ai.model)}" placeholder="e.g. gpt-4o-mini or gemini-2.5-flash">
          </div>
          <div class="og-field">
            <label class="og-label">API Key ${ai.has_api_key ? '<span class="og-badge og-badge-ok">Stored Server-Side</span>' : ''}</label>
            <input class="og-input" id="aiApiKey" type="password" placeholder="${ai.has_api_key ? 'Leave blank to keep existing key' : 'Enter API key'}">
          </div>
          <div class="og-field">
            <label class="og-label">Custom Endpoint URL (if Custom)</label>
            <input class="og-input" id="aiEndpoint" value="${esc(ai.endpoint)}" placeholder="https://api.example.com/v1/chat/completions">
          </div>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
          <button class="og-btn og-btn-primary" id="btnSaveAi">Save AI Configuration</button>
          ${ai.has_api_key ? '<button class="og-btn og-btn-danger" id="btnClearAiKey">Clear Stored API Key</button>' : ''}
        </div>
      </div>
    `;

    document.getElementById('btnSaveAi').addEventListener('click', async () => {
      await api('/api/ai.php', {
        method: 'POST',
        json: {
          action: 'save_settings',
          enabled: document.getElementById('aiEnabled').checked,
          provider: document.getElementById('aiProvider').value,
          model: document.getElementById('aiModel').value.trim(),
          api_key: document.getElementById('aiApiKey').value.trim(),
          endpoint: document.getElementById('aiEndpoint').value.trim(),
        },
      });
      toast('AI settings saved', 'success');
      renderAiSection(container);
    });

    const clr = document.getElementById('btnClearAiKey');
    if (clr) {
      clr.addEventListener('click', async () => {
        await api('/api/ai.php', { method: 'POST', json: { action: 'save_settings', enabled: false, provider: 'none', clear_api_key: true } });
        toast('API key removed', 'success');
        renderAiSection(container);
      });
    }
  }

  // ==================== 13. SHARE MANAGEMENT & SHARE MODAL ====================
  function openShareModal(resourceType, resourceId, title) {
    const root = document.getElementById('modalRoot');
    root.innerHTML = `
      <div class="og-modal-backdrop" id="shareModalBg">
        <div class="og-modal">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
            <h3 style="margin:0;">Create Private Share Link</h3>
            <button class="og-btn og-btn-sm og-btn-ghost" id="closeShareModal">✕</button>
          </div>
          <p class="og-help" style="margin-top:0;">Sharing ${esc(resourceType)}: <strong>${esc(title)}</strong></p>
          <div class="og-field">
            <label class="og-label">Label (optional)</label>
            <input class="og-input" id="shLabel" placeholder="e.g., Family Weekend Link">
          </div>
          <div class="og-field">
            <label class="og-label">Expiration</label>
            <select class="og-select" id="shExpiry">
              <option value="1h">1 Hour</option>
              <option value="24h">24 Hours</option>
              <option value="7d" selected>7 Days</option>
              <option value="30d">30 Days</option>
              <option value="custom">Custom Date &amp; Time</option>
              <option value="never">Never Expire</option>
            </select>
          </div>
          <div class="og-field hidden" id="shCustomWrap">
            <label class="og-label">Custom Expiration Date</label>
            <input class="og-input" id="shCustomDate" type="datetime-local">
          </div>
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
            <div class="og-field">
              <label class="og-label">Optional Password</label>
              <input class="og-input" id="shPass" type="password" placeholder="Leave blank for none">
            </div>
            <div class="og-field">
              <label class="og-label">Max Visits (optional)</label>
              <input class="og-input" id="shMaxVisits" type="number" min="1" placeholder="Unlimited">
            </div>
          </div>
          <div style="display:flex; flex-direction:column; gap:8px; margin-bottom:18px; font-size:13.5px;">
            <label><input type="checkbox" id="shDownload" checked> Allow original download</label>
            <label><input type="checkbox" id="shViewerOnly"> Viewer-only mode (disables downloads)</label>
            <label><input type="checkbox" id="shExposeGps"> Expose exact GPS coordinates on shared page (off by default)</label>
          </div>
          <div id="shResultBox" class="og-alert og-alert-success hidden"></div>
          <div style="display:flex; justify-content:flex-end; gap:8px;">
            <button class="og-btn" id="cancelShareModal">Close</button>
            <button class="og-btn og-btn-primary" id="submitShareModal">Generate Share Link</button>
          </div>
        </div>
      </div>
    `;

    const expSel = document.getElementById('shExpiry');
    expSel.addEventListener('change', () => {
      document.getElementById('shCustomWrap').classList.toggle('hidden', expSel.value !== 'custom');
    });

    const close = () => { root.innerHTML = ''; };
    document.getElementById('closeShareModal').addEventListener('click', close);
    document.getElementById('cancelShareModal').addEventListener('click', close);

    document.getElementById('submitShareModal').addEventListener('click', async () => {
      const payload = {
        action: 'create',
        resource_type: resourceType,
        photo_id: resourceType === 'photo' ? resourceId : null,
        album_id: resourceType === 'album' ? resourceId : null,
        label: document.getElementById('shLabel').value.trim(),
        expiry_preset: expSel.value,
        custom_expires_at: document.getElementById('shCustomDate').value,
        password: document.getElementById('shPass').value,
        max_visits: document.getElementById('shMaxVisits').value || null,
        allow_download: document.getElementById('shDownload').checked,
        viewer_only: document.getElementById('shViewerOnly').checked,
        expose_gps: document.getElementById('shExposeGps').checked,
      };
      const res = await api('/api/share.php', { method: 'POST', json: payload });
      const box = document.getElementById('shResultBox');
      box.classList.remove('hidden');
      box.innerHTML = `
        <strong>Share URL Ready:</strong><br>
        <input class="og-input" style="margin-top:6px;" readonly value="${esc(res.share.share_url)}" onclick="this.select()">
      `;
      navigator.clipboard?.writeText(res.share.share_url).catch(() => {});
      toast('Share link generated and copied', 'success');
    });
  }

  async function renderSharesSection(container) {
    const res = await api('/api/share.php');
    const shares = res.shares || [];
    container.innerHTML = `
      <div class="og-toolbar">
        <h1 style="margin:0; font-size:22px;">Private Share Links</h1>
      </div>
      <div class="og-card">
        ${shares.length === 0 ? '<p class="og-help">No share links generated yet. Use the Share button on any photo or album.</p>' : `
          <div class="og-table-wrap">
            <table class="og-table">
              <thead><tr><th>Target</th><th>Status</th><th>Visits</th><th>Created</th><th>Expires</th><th>Actions</th></tr></thead>
              <tbody>
                ${shares.map((s) => {
                  const badge = s.status === 'active' ? 'og-badge-ok' : (s.status === 'revoked' ? 'og-badge-err' : 'og-badge-warn');
                  return `
                    <tr>
                      <td>
                        <strong>${esc(s.target_title)}</strong> <span class="og-badge">${esc(s.resource_type)}</span>
                        ${s.label ? `<div class="og-help">${esc(s.label)}</div>` : ''}
                      </td>
                      <td><span class="og-badge ${badge}">${esc(s.status)}</span></td>
                      <td>${s.visit_count}${s.max_visits ? ` / ${s.max_visits}` : ''}</td>
                      <td>${esc(s.created_at)}</td>
                      <td>${esc(s.expires_at || 'Never')}</td>
                      <td style="display:flex; gap:6px; flex-wrap:wrap;">
                        <button class="og-btn og-btn-sm" data-copy-url="${esc(s.share_url)}">Copy URL</button>
                        ${s.status === 'active' ? `<button class="og-btn og-btn-sm og-btn-danger" data-revoke-id="${s.id}">Revoke</button>` : ''}
                        <button class="og-btn og-btn-sm" data-del-share="${s.id}">Delete</button>
                      </td>
                    </tr>
                  `;
                }).join('')}
              </tbody>
            </table>
          </div>
        `}
      </div>
    `;

    container.querySelectorAll('[data-copy-url]').forEach((b) => {
      b.addEventListener('click', () => {
        navigator.clipboard?.writeText(b.dataset.copyUrl);
        toast('Share link copied', 'success');
      });
    });

    container.querySelectorAll('[data-revoke-id]').forEach((b) => {
      b.addEventListener('click', async () => {
        await api('/api/share.php', { method: 'POST', json: { action: 'revoke', id: Number(b.dataset.revokeId) } });
        toast('Share link revoked immediately', 'success');
        renderSharesSection(container);
      });
    });

    container.querySelectorAll('[data-del-share]').forEach((b) => {
      b.addEventListener('click', async () => {
        await api('/api/share.php', { method: 'POST', json: { action: 'delete', id: Number(b.dataset.delShare) } });
        renderSharesSection(container);
      });
    });
  }

  // ==================== 11. STORAGE & DUPLICATES ====================
  async function renderStorageSection(container) {
    const [dashRes, setRes, dupRes] = await Promise.all([
      api('/api/admin.php?action=dashboard'),
      api('/api/admin.php?action=settings'),
      api('/api/photos.php?action=duplicates'),
    ]);
    const st = dashRes.stats;
    const cfg = setRes.settings;
    const groups = dupRes.groups || [];

    container.innerHTML = `
      <div class="og-toolbar"><h1 style="margin:0; font-size:22px;">Storage &amp; Duplicate Manager</h1></div>
      <div class="og-card" style="margin-bottom:18px;">
        <h3 style="margin-top:0;">Hosting Storage &amp; Upload Limits</h3>
        <p class="og-help">Used: <strong>${fmtBytes(st.storage_bytes)}</strong> · PHP limits: <code>upload_max_filesize=${esc(cfg.php_upload_max)}</code>, <code>post_max_size=${esc(cfg.php_post_max)}</code></p>
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:12px;">
          <div class="og-field">
            <label class="og-label">Max Upload per Image (MB)</label>
            <input class="og-input" id="cfgMaxMb" type="number" min="1" max="64" value="${cfg.max_upload_mb}">
          </div>
          <div class="og-field">
            <label class="og-label">Storage Quota Warning Threshold (MB)</label>
            <input class="og-input" id="cfgQuotaMb" type="number" min="100" value="${cfg.storage_quota_mb}">
          </div>
          <div class="og-field">
            <label class="og-label">Session Timeout (minutes)</label>
            <input class="og-input" id="cfgTimeout" type="number" min="10" max="1440" value="${cfg.session_timeout_minutes}">
          </div>
        </div>
        <button class="og-btn og-btn-primary" id="btnSaveStorage">Save Storage Settings</button>
      </div>

      <div class="og-card">
        <h3 style="margin-top:0;">Duplicate Photos (SHA-256 Match)</h3>
        ${groups.length === 0 ? '<p class="og-help">No duplicate photos found in your gallery.</p>' : groups.map((g) => `
          <div style="border:1px solid var(--border-subtle); border-radius:12px; padding:12px; margin-bottom:12px;">
            <div class="og-help" style="margin-bottom:8px;">SHA-256: <code>${esc(g.sha256_hash)}</code> (${g.count} copies)</div>
            <div style="display:flex; gap:10px; flex-wrap:wrap;">
              ${g.photos.map((p) => `
                <div style="width:140px; background:var(--bg-secondary); border-radius:10px; padding:8px;">
                  <img src="${esc(p.thumb_url)}" style="width:100%; height:90px; object-fit:cover; border-radius:6px;">
                  <div style="font-size:12px; margin:6px 0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${esc(p.display_title)}</div>
                  <button class="og-btn og-btn-sm og-btn-danger" style="width:100%;" data-del-dup="${p.id}">Move to Trash</button>
                </div>
              `).join('')}
            </div>
          </div>
        `).join('')}
      </div>
    `;

    document.getElementById('btnSaveStorage').addEventListener('click', async () => {
      await api('/api/admin.php', {
        method: 'POST',
        json: {
          action: 'save_storage',
          max_upload_mb: Number(document.getElementById('cfgMaxMb').value),
          storage_quota_mb: Number(document.getElementById('cfgQuotaMb').value),
          session_timeout_minutes: Number(document.getElementById('cfgTimeout').value),
          allowed_formats: cfg.allowed_formats.split(','),
        },
      });
      toast('Storage settings saved', 'success');
    });

    container.querySelectorAll('[data-del-dup]').forEach((b) => {
      b.addEventListener('click', async () => {
        await api('/api/photos.php', { method: 'POST', json: { action: 'soft_delete', id: Number(b.dataset.delDup) } });
        toast('Duplicate moved to Trash', 'success');
        renderStorageSection(container);
      });
    });
  }

  // ==================== 12. SECURITY & LOGS ====================
  async function renderSecuritySection(container) {
    const res = await api('/api/admin.php?action=logs');
    container.innerHTML = `
      <div class="og-toolbar"><h1 style="margin:0; font-size:22px;">Security &amp; Activity Logs</h1></div>
      <div class="og-card" style="margin-bottom:18px;">
        <h3 style="margin-top:0;">Change Administrator Password</h3>
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:12px;">
          <div class="og-field"><label class="og-label">Current Password</label><input class="og-input" id="curPass" type="password"></div>
          <div class="og-field"><label class="og-label">New Password (min 8 chars)</label><input class="og-input" id="newPass" type="password"></div>
          <div class="og-field"><label class="og-label">Confirm New Password</label><input class="og-input" id="confPass" type="password"></div>
        </div>
        <button class="og-btn og-btn-primary" id="btnChangePass">Update Password</button>
      </div>

      <div class="og-card">
        <h3 style="margin-top:0;">Audit Activity Logs</h3>
        <div class="og-table-wrap">
          <table class="og-table">
            <thead><tr><th>Event</th><th>Actor</th><th>IP</th><th>Target</th><th>Timestamp</th></tr></thead>
            <tbody>
              ${(res.logs || []).map((l) => `
                <tr>
                  <td><strong>${esc(l.event_type)}</strong></td>
                  <td>${esc(l.actor)}</td>
                  <td>${esc(l.ip_address)}</td>
                  <td>${esc((l.target_type || '') + (l.target_id ? ' #' + l.target_id : ''))}</td>
                  <td>${esc(l.created_at)}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    `;

    document.getElementById('btnChangePass').addEventListener('click', async () => {
      await api('/api/auth.php?action=change_password', {
        method: 'POST',
        json: {
          current_password: document.getElementById('curPass').value,
          new_password: document.getElementById('newPass').value,
          confirm_password: document.getElementById('confPass').value,
        },
      });
      toast('Password updated', 'success');
      document.getElementById('curPass').value = '';
      document.getElementById('newPass').value = '';
      document.getElementById('confPass').value = '';
    });
  }

  // ==================== 13. SYSTEM SETTINGS, BRANDING & PERMANENT CREDITS ====================
  async function renderSettingsSection(container) {
    const res = await api('/api/admin.php?action=settings');
    const s = res.settings;
    const credits = res.credits;

    container.innerHTML = `
      <div class="og-toolbar">
        <h1 style="margin:0; font-size:22px;">System Settings &amp; Branding</h1>
        <a class="og-btn og-btn-sm" href="${esc(url('/api/admin.php?action=export_metadata'))}">⬇ Export Metadata Backup (JSON)</a>
      </div>

      <div class="og-card" style="margin-bottom:18px;">
        <h3 style="margin-top:0;">Personal Gallery Identity</h3>
        <p class="og-help">Customize your personal gallery title, tagline, and logo. Developer credits remain permanently attributed to memorables, AK33Studios &amp; BB's Editz.</p>
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:12px;">
          <div class="og-field">
            <label class="og-label">Website / Gallery Name</label>
            <input class="og-input" id="setSiteName" value="${esc(s.site_name)}">
          </div>
          <div class="og-field">
            <label class="og-label">Gallery Tagline</label>
            <input class="og-input" id="setTagline" value="${esc(s.site_tagline)}">
          </div>
          <div class="og-field">
            <label class="og-label">Owner / Display Name</label>
            <input class="og-input" id="setOwner" value="${esc(s.owner_name)}">
          </div>
          <div class="og-field">
            <label class="og-label">Default Theme</label>
            <select class="og-select" id="setTheme">
              <option value="dark" ${s.theme_mode === 'dark' ? 'selected' : ''}>Cinematic Dark (#080808)</option>
              <option value="light" ${s.theme_mode === 'light' ? 'selected' : ''}>Clean Light</option>
            </select>
          </div>
        </div>
        <div class="og-field">
          <label class="og-label">Website Description</label>
          <textarea class="og-textarea" id="setDesc" rows="2">${esc(s.site_description)}</textarea>
        </div>
        <div class="og-field">
          <label class="og-label">Custom Gallery Logo (PNG/JPG/WEBP, max 2 MB)</label>
          <input class="og-input" id="setLogoFile" type="file" accept=".png,.jpg,.jpeg,.webp">
          ${s.has_custom_logo ? '<label style="margin-top:6px; font-size:13px;"><input type="checkbox" id="setRemoveLogo"> Remove current custom logo</label>' : ''}
        </div>
        <button class="og-btn og-btn-primary" id="btnSaveBranding">Save Personal Branding</button>
      </div>

      <div class="og-card" style="border-color:var(--border-strong);">
        <h3 style="margin-top:0;">About &amp; Developer Credits</h3>
        <p style="margin:6px 0;"><strong>${esc(credits.product)} ${esc(credits.version || 'v1.0.0')}</strong></p>
        <p style="margin:4px 0; color:var(--text-secondary);">
          Credits: <strong>${esc(credits.maker)}</strong>, <strong>${esc(credits.developer)}</strong> &amp;
          <a href="${esc(credits.youtube || 'https://www.youtube.com/@bbseditz')}" target="_blank" rel="noopener noreferrer" style="text-decoration:underline;"><strong>${esc(credits.partner || "BB's Editz")}</strong></a>
        </p>
        <p style="margin:4px 0 12px; color:var(--text-muted); font-size:13px;">${esc(credits.copyright)}</p>
        <div class="og-alert og-alert-warning" style="margin-bottom:0; font-size:13px;">
          ${esc(credits.notice)}
        </div>
      </div>
    `;

    document.getElementById('btnSaveBranding').addEventListener('click', async () => {
      const fd = new FormData();
      fd.append('csrf_token', csrfToken);
      fd.append('site_name', document.getElementById('setSiteName').value.trim());
      fd.append('site_tagline', document.getElementById('setTagline').value.trim());
      fd.append('owner_name', document.getElementById('setOwner').value.trim());
      fd.append('site_description', document.getElementById('setDesc').value.trim());
      fd.append('theme_mode', document.getElementById('setTheme').value);
      if (document.getElementById('setRemoveLogo')?.checked) fd.append('remove_logo', '1');
      const lf = document.getElementById('setLogoFile').files[0];
      if (lf) fd.append('site_logo', lf);

      const r = await fetch(url('/api/admin.php?action=save_branding'), {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrfToken },
        body: fd,
      });
      const data = await r.json();
      if (!r.ok || !data.ok) {
        toast(data.error || 'Failed to update branding', 'error');
        return;
      }
      BOOT.branding = data.branding;
      document.title = `${data.branding.site_name} — ONLINE GALLERY`;
      const sNameEl = document.getElementById('sidebarSiteName');
      const sTagEl = document.getElementById('sidebarTagline');
      if (sNameEl) sNameEl.textContent = data.branding.site_name;
      if (sTagEl) sTagEl.textContent = data.branding.site_tagline;
      toast('Gallery branding updated', 'success');
      renderSettingsSection(container);
    });
  }

  // ==================== APP INITIALIZATION ====================
  function initAuthenticatedApp() {
    document.querySelectorAll('[data-section]').forEach((btn) => {
      btn.addEventListener('click', () => navigate(btn.dataset.section, btn.dataset.section === 'gallery'));
    });

    const topUp = document.getElementById('btnTopUpload');
    if (topUp) topUp.addEventListener('click', () => navigate('upload'));

    const mobileBtn = document.getElementById('btnMobileMenu');
    const sidebar = document.getElementById('ogSidebar');
    if (mobileBtn && sidebar) {
      mobileBtn.addEventListener('click', () => sidebar.classList.toggle('is-open'));
    }

    const searchInput = document.getElementById('globalSearchInput');
    let searchTimer = null;
    if (searchInput) {
      searchInput.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
          state.filters.q = searchInput.value.trim();
          navigate('gallery');
        }, 320);
      });
    }

    const logoutBtn = document.getElementById('btnLogout');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', async () => {
        await api('/api/auth.php?action=logout', { method: 'POST', json: {} });
        window.location.href = url('/?nosplash=1');
      });
    }

    navigate(state.section);
  }

  runSplash();
  initTheme();
  if (BOOT.authenticated) {
    initAuthenticatedApp();
  } else {
    initLogin();
  }
})();
