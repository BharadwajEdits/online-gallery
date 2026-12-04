/**
 * ONLINE GALLERY - Isolated Share Viewer Script
 * Made by Memorable | Developed by AK33Studios
 * Copyright (c) 2026 Memorable × AK33Studios. All Rights Reserved.
 */

(function () {
  const BOOT = window.OG_SHARE_BOOT || {};
  const photos = BOOT.photos || [];

  function esc(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  const unlockForm = document.getElementById('shareUnlockForm');
  if (unlockForm) {
    unlockForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const errBox = document.getElementById('shareErr');
      errBox.classList.add('hidden');
      const res = await fetch(BOOT.unlockUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          token: BOOT.token,
          password: document.getElementById('sharePassword').value,
        }),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) {
        errBox.textContent = data.error || 'Incorrect password.';
        errBox.classList.remove('hidden');
        return;
      }
      window.location.reload();
    });
    return;
  }

  const mount = document.getElementById('shareGalleryMount');
  if (!mount) return;

  if (photos.length === 0) {
    mount.innerHTML = '<div class="og-card"><p class="og-help">No photos are available in this share.</p></div>';
    return;
  }

  if (photos.length === 1) {
    const p = photos[0];
    mount.innerHTML = `
      <div class="og-card" style="max-width:960px; margin:0 auto; text-align:center;">
        <img src="${esc(p.preview_url)}" alt="${esc(p.display_title)}" style="max-width:100%; max-height:76vh; border-radius:12px; cursor:zoom-in;" id="singleShareImg">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-top:14px;">
          <div style="text-align:left;">
            <strong>${esc(p.display_title)}</strong>
            <div class="og-help">${p.width} × ${p.height} px${p.place ? ' · ' + esc(p.place) : ''}${p.gps ? ' · GPS: ' + esc(p.gps) : ''}</div>
          </div>
          ${p.download_url ? `<a class="og-btn og-btn-primary og-btn-sm" href="${esc(p.download_url)}">⬇ Download Original</a>` : ''}
        </div>
      </div>
    `;
    document.getElementById('singleShareImg').addEventListener('click', () => openShareLightbox(0));
  } else {
    mount.innerHTML = `
      <div class="og-gallery-masonry">
        ${photos.map((p, idx) => `
          <article class="og-photo-card" data-idx="${idx}">
            <div class="og-photo-media">
              <img src="${esc(p.thumb_url)}" alt="${esc(p.display_title)}" loading="lazy">
              <div class="og-photo-overlay">
                <div class="og-photo-actions-top">
                  <span></span>
                  ${p.download_url ? `<a class="og-icon-pill" href="${esc(p.download_url)}" title="Download" onclick="event.stopPropagation()">⬇</a>` : ''}
                </div>
                <div class="og-photo-title">${esc(p.display_title)}</div>
              </div>
            </div>
          </article>
        `).join('')}
      </div>
    `;
    mount.querySelectorAll('.og-photo-card').forEach((card) => {
      card.addEventListener('click', () => openShareLightbox(Number(card.dataset.idx)));
    });
  }

  let curIdx = -1;
  let zoom = 1;

  function openShareLightbox(idx) {
    curIdx = idx;
    zoom = 1;
    const p = photos[idx];
    const root = document.getElementById('shareLightboxRoot');
    root.innerHTML = `
      <div class="og-lightbox no-panel">
        <div class="og-lightbox-stage" id="shStage">
          <div class="og-lb-topbar">
            <div><strong>${esc(p.display_title)}</strong></div>
            <div style="display:flex; gap:6px;">
              <button class="og-btn og-btn-sm" id="shZoomOut">−</button>
              <button class="og-btn og-btn-sm" id="shZoomIn">+</button>
              ${p.download_url ? `<a class="og-btn og-btn-sm" href="${esc(p.download_url)}">⬇ Original</a>` : ''}
              <button class="og-btn og-btn-sm" id="shClose">✕</button>
            </div>
          </div>
          ${photos.length > 1 ? '<button class="og-lb-nav og-lb-prev" id="shPrev">‹</button><button class="og-lb-nav og-lb-next" id="shNext">›</button>' : ''}
          <img id="shImg" src="${esc(p.preview_url)}" alt="${esc(p.display_title)}">
        </div>
      </div>
    `;
    const img = document.getElementById('shImg');
    document.getElementById('shZoomIn').addEventListener('click', () => { zoom = Math.min(3.5, zoom + 0.5); img.style.transform = `scale(${zoom})`; });
    document.getElementById('shZoomOut').addEventListener('click', () => { zoom = Math.max(1, zoom - 0.5); img.style.transform = `scale(${zoom})`; });
    document.getElementById('shClose').addEventListener('click', () => { curIdx = -1; root.innerHTML = ''; });
    document.getElementById('shPrev')?.addEventListener('click', () => openShareLightbox((idx - 1 + photos.length) % photos.length));
    document.getElementById('shNext')?.addEventListener('click', () => openShareLightbox((idx + 1) % photos.length));

    let touchX = 0;
    const st = document.getElementById('shStage');
    st.addEventListener('touchstart', (e) => { touchX = e.changedTouches[0].screenX; }, { passive: true });
    st.addEventListener('touchend', (e) => {
      const dx = e.changedTouches[0].screenX - touchX;
      if (Math.abs(dx) > 48 && photos.length > 1) {
        openShareLightbox(dx < 0 ? (idx + 1) % photos.length : (idx - 1 + photos.length) % photos.length);
      }
    }, { passive: true });
  }

  document.addEventListener('keydown', (e) => {
    if (curIdx < 0) return;
    if (e.key === 'Escape') { curIdx = -1; document.getElementById('shareLightboxRoot').innerHTML = ''; }
    else if (e.key === 'ArrowRight' && photos.length > 1) openShareLightbox((curIdx + 1) % photos.length);
    else if (e.key === 'ArrowLeft' && photos.length > 1) openShareLightbox((curIdx - 1 + photos.length) % photos.length);
  });
})();
