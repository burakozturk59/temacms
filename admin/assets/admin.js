(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const ADMIN = document.body.dataset.admin || '';
  const CSRF = $('meta[name=csrf]')?.content || '';
  const uid = (p) => p + Math.random().toString(36).slice(2, 8) + Date.now().toString(36).slice(-3);

  /* ---------- helpers ---------- */
  function freshIds(root) {
    $$('[id]', root).forEach(el => {
      const old = el.id, nu = uid('f');
      el.id = nu;
      $$(`label[for="${old}"]`, root).forEach(l => l.htmlFor = nu);
    });
  }
  function fromTemplate(tpl, replacements) {
    let html = tpl.innerHTML;
    for (const [k, v] of Object.entries(replacements)) html = html.split(k).join(v);
    const wrap = document.createElement('div');
    wrap.innerHTML = html.trim();
    const el = wrap.firstElementChild;
    freshIds(el);
    return el;
  }
  function markDirty(el) { const f = el.form || el.closest?.('form'); if (f?.matches('[data-unsaved]')) f.dataset.dirty = '1'; }
  function initAll(root) { initRte(root); }

  /* ---------- toasts ---------- */
  const toastBox = $('[data-toasts]');
  const dismiss = t => { t.classList.add('out'); setTimeout(() => t.remove(), 300); };
  $$('.toast', toastBox).forEach(t => setTimeout(() => dismiss(t), t.classList.contains('toast-error') ? 9000 : 4500));
  document.addEventListener('click', e => { const x = e.target.closest('.toast-x'); if (x) dismiss(x.closest('.toast')); });
  window.toast = (msg, type = 'success') => {
    if (!toastBox) return;
    const t = document.createElement('div'); t.className = 'toast toast-' + type; t.setAttribute('role', 'status');
    t.innerHTML = '<span class="toast-ic">' + (type === 'error' ? '!' : '✓') + '</span><span></span><button type="button" class="toast-x" aria-label="Kapat">✕</button>';
    t.children[1].textContent = msg; toastBox.appendChild(t); setTimeout(() => dismiss(t), 4500);
  };

  /* ---------- Ctrl/⌘ + S saves the main form ---------- */
  document.addEventListener('keydown', e => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
      const f = $('form[data-unsaved]') || $('.content form[method=post]');
      if (!f) return;
      e.preventDefault();
      if (f.requestSubmit) f.requestSubmit(); else f.submit();
    }
  });

  /* ---------- confirm ---------- */
  document.addEventListener('submit', e => {
    const f = e.target;
    if (f.dataset.confirm && !confirm(f.dataset.confirm)) { e.preventDefault(); return; }
    // sync rich text editors
    $$('[data-rte]', f).forEach(syncRte);
    f.dataset.dirty = '';
    const b = $('[data-loading]', f);
    if (b) setTimeout(() => { b.disabled = true; b.textContent = b.dataset.loading; });
  });
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-confirm-click]');
    if (b && !confirm(b.dataset.confirmClick)) e.preventDefault();
  });

  /* ---------- unsaved changes ---------- */
  document.addEventListener('input', e => markDirty(e.target));
  window.addEventListener('beforeunload', e => {
    if ($$('form[data-unsaved]').some(f => f.dataset.dirty === '1')) { e.preventDefault(); e.returnValue = ''; }
  });

  /* ---------- slug ---------- */
  const slugify = s => s.toLocaleLowerCase('tr').replace(/ç/g, 'c').replace(/ğ/g, 'g').replace(/ı/g, 'i').replace(/ö/g, 'o').replace(/ş/g, 's').replace(/ü/g, 'u')
    .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
  const slugSrc = $('[data-slug-source]'), slugTgt = $('[data-slug-target]');
  if (slugSrc && slugTgt) {
    let manual = slugTgt.value !== '';
    slugTgt.addEventListener('input', () => manual = slugTgt.value !== '');
    slugSrc.addEventListener('input', () => { if (!manual) slugTgt.placeholder = slugify(slugSrc.value) || 'otomatik'; });
  }

  /* ---------- modals ---------- */
  const openModal = m => { m.hidden = false; };
  const closeModal = m => { m.hidden = true; };
  document.addEventListener('click', e => {
    const o = e.target.closest('[data-open]');
    if (o) { openModal($(o.dataset.open)); return; }
    if (e.target.closest('[data-close-modal]')) { closeModal(e.target.closest('.modal')); return; }
    if (e.target.classList.contains('modal')) closeModal(e.target);
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') $$('.modal:not([hidden])').forEach(closeModal); });

  /* ---------- section builder ---------- */
  const sections = $('#sections');
  const picker = $('#section-picker');
  const updateEmpty = () => { const em = $('.empty-sections'); if (em && sections) em.hidden = sections.children.length > 0; };

  document.addEventListener('click', e => {
    const t = e.target;
    if (t.closest('[data-open-picker]')) { openModal(picker); return; }

    const add = t.closest('[data-add-section]');
    if (add) {
      const tpl = $('#tpl-section-' + add.dataset.addSection);
      const el = fromTemplate(tpl, { '__S__': uid('n') });
      sections.appendChild(el);
      initAll(el);
      closeModal(picker); updateEmpty(); markDirty(sections);
      el.scrollIntoView({ behavior: 'smooth', block: 'start' });
      return;
    }

    const card = t.closest('[data-section]');
    if (card) {
      if (t.closest('[data-remove-section]')) {
        if (confirm('Bu bölüm silinsin mi?')) { card.remove(); updateEmpty(); markDirty(sections); }
        return;
      }
      if (t.closest('[data-duplicate]')) {
        $$('[data-rte]', card).forEach(syncRte);
        const clone = card.cloneNode(true);
        // copy live values (cloneNode keeps attributes, not current values for selects/textarea)
        const src = $$('input,select,textarea', card), dst = $$('input,select,textarea', clone);
        src.forEach((s, i) => { if (s.type === 'checkbox' || s.type === 'radio') dst[i].checked = s.checked; else dst[i].value = s.value; });
        const oldKey = (card.querySelector('[name^="sections["]').name.match(/^sections\[([^\]]+)\]/) || [])[1];
        const newKey = uid('d');
        $$('[name]', clone).forEach(i => i.name = i.name.replace(`sections[${oldKey}]`, `sections[${newKey}]`));
        $$('template', clone).forEach(tp => tp.innerHTML = tp.innerHTML.split(`sections[${oldKey}]`).join(`sections[${newKey}]`));
        freshIds(clone);
        const cu = $('[data-section-uid]', clone); if (cu) cu.value = ''; // the copy is a new section
        card.after(clone); initAll(clone); markDirty(sections);
        return;
      }
      const mv = t.closest('[data-move]');
      if (mv && !t.closest('.repeater-item')) {
        if (mv.dataset.move === 'up' && card.previousElementSibling) card.previousElementSibling.before(card);
        if (mv.dataset.move === 'down' && card.nextElementSibling) card.nextElementSibling.after(card);
        markDirty(sections); return;
      }
      if (t.closest('.section-tools') || t.closest('.drag')) return;
      if (t.closest('[data-toggle-section]')) { card.classList.toggle('open'); return; }
    }

    if (t.closest('[data-expand-all]')) {
      const cards = $$('[data-section]'); const anyClosed = cards.some(c => !c.classList.contains('open'));
      cards.forEach(c => c.classList.toggle('open', anyClosed));
    }
  });
  document.addEventListener('change', e => {
    if (e.target.matches('[data-hide-section]')) e.target.closest('[data-section]').classList.toggle('is-hidden', e.target.checked);
  });
  // live summary
  document.addEventListener('input', e => {
    const card = e.target.closest('[data-section]');
    if (card && !e.target.closest('.repeater') && /\[data\]\[(title|heading)\]$/.test(e.target.name || '')) {
      const s = $('[data-summary]', card); if (s) s.textContent = e.target.value;
    }
    const item = e.target.closest('.repeater-item');
    if (item && e.target === $('.repeater-body input, .repeater-body textarea', item)) {
      $('.repeater-title', item).textContent = e.target.value || 'Öğe';
    }
  });

  /* ---------- section presets ---------- */
  if (picker && picker.dataset.presetUrls) {
    const urls = JSON.parse(picker.dataset.presetUrls);
    const post = (url, fd) => { fd.append('_csrf', CSRF); return fetch(url, { method: 'POST', body: fd }).then(r => r.json()); };
    picker.addEventListener('click', e => {
      const tab = e.target.closest('[data-picker-tab]');
      if (tab) {
        $$('[data-picker-tab]', picker).forEach(b => b.classList.toggle('on', b === tab));
        $$('[data-picker-pane]', picker).forEach(p => p.hidden = p.dataset.pickerPane !== tab.dataset.pickerTab);
        return;
      }
      const add = e.target.closest('[data-add-preset]');
      if (add) {
        const fd = new FormData(); fd.append('preset', add.dataset.addPreset);
        add.disabled = true;
        post(urls.card, fd).then(d => {
          add.disabled = false;
          if (!d.html) return alert(d.error || 'Eklenemedi');
          const wrap = document.createElement('div'); wrap.innerHTML = d.html.trim();
          const el = wrap.firstElementChild; freshIds(el);
          sections.appendChild(el); initAll(el); closeModal(picker); updateEmpty(); markDirty(sections);
          el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
        return;
      }
      const del = e.target.closest('[data-delete-preset]');
      if (del && confirm('Bu hazır bölüm silinsin mi?')) {
        const fd = new FormData(); fd.append('preset', del.dataset.deletePreset);
        post(urls.delete, fd).then(() => { del.closest('.preset-item').remove(); const g = $('[data-saved-presets]', picker); $('.preset-empty', g).hidden = !!$('.preset-item', g); });
      }
    });
    document.addEventListener('click', e => {
      const b = e.target.closest('[data-save-preset]');
      if (!b) return;
      const card = b.closest('[data-section]');
      const def = ($('[data-summary]', card)?.textContent || $('.section-head strong', card).textContent).trim();
      const name = prompt('Hazır bölüm adı:', def);
      if (!name) return;
      $$('[data-rte]', card).forEach(syncRte);
      const fd = new FormData();
      $$('input[name],select[name],textarea[name]', card).forEach(i => {
        if (i.closest('template')) return;
        if ((i.type === 'checkbox' || i.type === 'radio') && !i.checked) return;
        fd.append(i.name, i.value);
      });
      fd.append('name', name);
      post(urls.save, fd).then(d => {
        if (!d.ok) return alert(d.error || 'Kaydedilemedi');
        const g = $('[data-saved-presets]', picker);
        const item = document.createElement('div'); item.className = 'picker-item preset-item';
        item.innerHTML = `<button type="button" class="preset-add" data-add-preset="${d.id}"><span class="section-icon">${d.icon}</span><strong></strong></button><button type="button" class="icon-btn danger" data-delete-preset="${d.id}" title="Sil">✕</button>`;
        $('strong', item).textContent = d.name;
        g.insertBefore(item, $('.preset-empty', g)); $('.preset-empty', g).hidden = true;
        b.textContent = '★'; setTimeout(() => b.textContent = '☆', 1500);
      });
    });
  }

  /* ---------- repeater ---------- */
  document.addEventListener('click', e => {
    const t = e.target;
    const addBtn = t.closest('[data-add-item]');
    if (addBtn) {
      const rep = addBtn.closest('[data-repeater]');
      const tpl = $(':scope > template', rep);
      const el = fromTemplate(tpl, { '__R__': uid('r') });
      $(':scope > .repeater-items', rep).appendChild(el);
      initAll(el); markDirty(rep);
      $('input,textarea', el)?.focus();
      return;
    }
    const item = t.closest('.repeater-item');
    if (!item) return;
    if (t.closest('[data-remove-item]')) { if (confirm('Silinsin mi?')) { markDirty(item); item.remove(); } return; }
    const mv = t.closest('[data-move]');
    if (mv) {
      if (mv.dataset.move === 'up' && item.previousElementSibling) item.previousElementSibling.before(item);
      if (mv.dataset.move === 'down' && item.nextElementSibling) item.nextElementSibling.after(item);
      markDirty(item); return;
    }
    if (t.closest('.repeater-head') && !t.closest('button')) item.classList.toggle('collapsed');
  });
  // collapse long repeaters initially
  $$('.repeater-items').forEach(list => { if (list.children.length > 3) $$(':scope > .repeater-item', list).forEach(i => i.classList.add('collapsed')); });

  /* ---------- drag & drop sorting (sections + repeater items) ---------- */
  let dragEl = null;
  document.addEventListener('mousedown', e => {
    const h = e.target.closest('.drag');
    if (!h) return;
    const el = h.closest('.repeater-item, [data-section]');
    if (el && !el.matches('tr')) el.draggable = true;
  });
  document.addEventListener('dragstart', e => {
    const el = e.target.closest?.('.repeater-item, [data-section], tr[data-id]');
    if (!el || !el.draggable) return;
    dragEl = el; el.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move';
    e.stopPropagation();
  });
  document.addEventListener('dragover', e => {
    if (!dragEl) return;
    const over = e.target.closest?.(dragEl.matches('tr') ? 'tr[data-id]' : (dragEl.matches('[data-section]') ? '[data-section]' : '.repeater-item'));
    if (!over || over === dragEl || over.parentElement !== dragEl.parentElement) return;
    e.preventDefault();
    const r = over.getBoundingClientRect();
    if (e.clientY < r.top + r.height / 2) over.before(dragEl); else over.after(dragEl);
  });
  document.addEventListener('dragend', () => {
    if (!dragEl) return;
    dragEl.classList.remove('dragging');
    if (!dragEl.matches('tr')) dragEl.draggable = false;
    const tbody = dragEl.closest('[data-sortable-rows]');
    if (tbody) {
      fetch(tbody.dataset.sortUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF }, body: JSON.stringify({ ids: $$('tr[data-id]', tbody).map(r => r.dataset.id) }) });
    } else markDirty(dragEl);
    dragEl = null;
  });

  /* ---------- media picker ---------- */
  const mediaModal = $('#media-modal');
  let mediaTarget = null;
  async function loadMedia() {
    const list = $('[data-media-list]', mediaModal);
    const res = await fetch(ADMIN + '/media?format=json', { headers: { 'Accept': 'application/json' } });
    const items = await res.json();
    list.innerHTML = items.filter(m => m.mime.startsWith('image/')).map(m =>
      `<button type="button" data-pick="${m.path}" data-url="${m.url}" title="${m.name.replace(/"/g, '')}"><img src="${m.url}" alt="" loading="lazy"></button>`).join('')
      || '<p class="muted">Henüz görsel yok. Sağ üstten yükleyebilirsiniz.</p>';
  }
  function setImage(field, path, urlStr) {
    const input = $('input[type=text]', field);
    input.value = path;
    $('.image-preview', field).innerHTML = path ? `<img src="${urlStr}" alt="">` : '<span>Görsel yok</span>';
    markDirty(field);
  }
  document.addEventListener('click', e => {
    const pick = e.target.closest('[data-pick-media]');
    if (pick) { mediaTarget = pick.closest('[data-image-field]'); openModal(mediaModal); loadMedia(); return; }
    const clr = e.target.closest('[data-clear-media]');
    if (clr) { setImage(clr.closest('[data-image-field]'), '', ''); return; }
    const chosen = e.target.closest('[data-pick]');
    if (chosen && mediaTarget) { setImage(mediaTarget, chosen.dataset.pick, chosen.dataset.url); closeModal(mediaModal); }
  });
  document.addEventListener('change', e => {
    if (e.target.matches('[data-image-field] input[type=text]')) {
      const v = e.target.value.trim();
      const base = ADMIN.replace(/\/[^/]+$/, '');
      setImage(e.target.closest('[data-image-field]'), v, /^https?:/.test(v) ? v : base + '/' + v.replace(/^\//, ''));
    }
  });
  async function uploadFiles(files) {
    const fd = new FormData();
    [...files].forEach(f => fd.append('files[]', f));
    fd.append('_csrf', CSRF);
    const res = await fetch(ADMIN + '/media/upload', { method: 'POST', body: fd });
    const data = await res.json().catch(() => ({}));
    if (data.errors && data.errors.length) alert(data.errors.join('\n'));
    return data.files || [];
  }
  $('[data-modal-upload]')?.addEventListener('change', async e => {
    const files = await uploadFiles(e.target.files);
    e.target.value = '';
    await loadMedia();
    if (files.length === 1 && mediaTarget) { setImage(mediaTarget, files[0].path, files[0].url); closeModal(mediaModal); }
  });

  /* dropzone on media page */
  const dz = $('[data-dropzone]');
  if (dz) {
    ['dragenter', 'dragover'].forEach(ev => dz.addEventListener(ev, e => { e.preventDefault(); dz.classList.add('over'); }));
    ['dragleave', 'drop'].forEach(ev => dz.addEventListener(ev, () => dz.classList.remove('over')));
    dz.addEventListener('drop', async e => { e.preventDefault(); await uploadFiles(e.dataTransfer.files); location.reload(); });
  }

  /* ---------- color sync ---------- */
  document.addEventListener('input', e => {
    if (e.target.matches('[data-color-sync]')) e.target.nextElementSibling.value = e.target.value;
    else if (e.target.matches('.color-field input[type=text]') && /^#[0-9a-f]{6}$/i.test(e.target.value)) e.target.previousElementSibling.value = e.target.value;
  });

  /* ---------- rich text ---------- */
  function syncRte(r) { const ta = $('textarea', r); const b = $('.rte-body', r); if (ta && b) ta.value = b.innerHTML.trim(); }
  function initRte(root) {
    $$('[data-rte]', root).forEach(r => {
      if (r.dataset.ready) return; r.dataset.ready = '1';
      $('.rte-body', r).addEventListener('input', () => { syncRte(r); markDirty(r); });
      $$('[data-cmd]', r).forEach(b => b.addEventListener('mousedown', e => {
        e.preventDefault();
        let val = b.dataset.val || null;
        if (b.dataset.cmd === 'createLink') { val = prompt('Bağlantı adresi:', 'https://'); if (!val) return; }
        document.execCommand(b.dataset.cmd, false, val);
        syncRte(r);
      }));
    });
  }
  initRte(document);

  /* ---------- tabs ---------- */
  $$('[data-tabs]').forEach(t => {
    $$('[data-tab]', t).forEach(b => b.addEventListener('click', () => {
      $$('[data-tab]', t).forEach(x => x.classList.toggle('active', x === b));
      $$('[data-panel]', t).forEach(p => p.hidden = p.dataset.panel !== b.dataset.tab);
    }));
    // Open the tab named in the URL hash (e.g. after a redirect to #e-posta-smtp)
    const h = location.hash.slice(1);
    if (h) $$('[data-tab]', t).find(b => b.dataset.tab === h)?.click();
  });

  /* ---------- autosave drafts (every 30 s while there are unsaved changes) ---------- */
  $$('form[data-autosave]').forEach(form => {
    const ind = document.createElement('div');
    ind.className = 'autosave-ind';
    ind.setAttribute('aria-live', 'polite');
    (form.querySelector('.side-actions') || form.querySelector('.editor-side .card'))?.prepend(ind);
    let busy = false;
    setInterval(() => {
      if (form.dataset.dirty !== '1' || busy) return;
      busy = true;
      $$('[data-rte]', form).forEach(syncRte);
      fetch(form.dataset.autosave, { method: 'POST', body: new FormData(form), headers: { 'X-CSRF-Token': CSRF } })
        .then(r => r.json()).then(d => { if (d.ok) ind.textContent = 'Taslak otomatik kaydedildi · ' + d.time; })
        .catch(() => {}).finally(() => { busy = false; });
    }, 30000);
  });
  document.addEventListener('click', e => { const d = e.target.closest('[data-dismiss]'); if (d) d.closest('[data-dismissable]')?.remove(); });

  /* ---------- live preview (split view, unsaved content rendered by the real theme) ---------- */
  $$('form[data-preview-url]').forEach(form => {
    const btn = $('[data-live-preview]', form);
    if (!btn) return;
    let panel = null, iframe = null, timer = null, seq = 0;
    const refresh = () => {
      if (!panel) return;
      $$('[data-rte]', form).forEach(syncRte);
      const fd = new FormData(form); fd.append('_id', form.dataset.previewId);
      const my = ++seq;
      panel.classList.add('is-loading');
      fetch(form.dataset.previewUrl, { method: 'POST', body: fd, headers: { 'X-CSRF-Token': CSRF } })
        .then(r => r.text()).then(html => {
          if (my !== seq || !iframe) return;
          let y = 0; try { y = iframe.contentWindow.scrollY; } catch (e) {}
          iframe.onload = () => { fit(); try { iframe.contentWindow.scrollTo(0, y); } catch (e) {} panel.classList.remove('is-loading'); };
          iframe.srcdoc = html;
        }).catch(() => panel.classList.remove('is-loading'));
    };
    const schedule = () => { clearTimeout(timer); timer = setTimeout(refresh, 900); };
    // desktop: render at 1280px and scale down to the panel so the real desktop layout shows
    const fit = () => {
      if (!panel || !iframe) return;
      const stage = $('.lp-stage', panel);
      if (panel.dataset.device === 'desktop') {
        const k = Math.min(1, stage.clientWidth / 1280);
        Object.assign(iframe.style, { width: '1280px', height: (stage.clientHeight / k) + 'px', transform: 'scale(' + k + ')', transformOrigin: '0 0' });
      } else {
        Object.assign(iframe.style, { width: '', height: '', transform: '', transformOrigin: '' });
      }
    };
    window.addEventListener('resize', fit);
    const open = () => {
      panel = document.createElement('div');
      panel.className = 'live-preview';
      panel.innerHTML = '<div class="lp-bar"><strong>Canlı önizleme</strong><span class="lp-note">Kaydedilmemiş hali</span>' +
        '<span class="lp-devices"><button type="button" class="on" data-lp="desktop">Masaüstü</button><button type="button" data-lp="mobile">Mobil</button></span>' +
        '<button type="button" class="icon-btn" data-lp-close title="Kapat">✕</button></div><div class="lp-stage"><iframe title="Canlı önizleme"></iframe></div>';
      form.appendChild(panel);
      iframe = $('iframe', panel);
      panel.dataset.device = 'desktop';
      form.classList.add('is-previewing');
      btn.classList.add('is-on');
      requestAnimationFrame(fit);
      panel.addEventListener('click', e => {
        const d = e.target.closest('[data-lp]');
        if (d) { $$('[data-lp]', panel).forEach(x => x.classList.toggle('on', x === d)); panel.dataset.device = d.dataset.lp; fit(); }
        if (e.target.closest('[data-lp-close]')) close();
      });
      refresh();
    };
    const close = () => { panel?.remove(); panel = iframe = null; form.classList.remove('is-previewing'); btn.classList.remove('is-on'); };
    btn.addEventListener('click', () => panel ? close() : open());
    form.addEventListener('input', () => panel && schedule());
    form.addEventListener('change', () => panel && schedule());
    const secs = $('#sections', form);
    if (secs) new MutationObserver(() => panel && schedule()).observe(secs, { childList: true, subtree: false });
  });

  /* ---------- live SEO panel (Rank Math style) ---------- */
  const seoPanel = $('[data-seo-panel]');
  if (seoPanel) {
    const form = seoPanel.closest('form');
    const ring = $('[data-seo-ring]', seoPanel), scoreEl = $('[data-seo-score]', seoPanel), summary = $('[data-seo-summary]', seoPanel);
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    let timer = null, seq = 0;
    const render = d => {
      ring.style.setProperty('--p', d.hasFocus ? d.score : 0);
      ring.classList.toggle('is-good', d.hasFocus && d.score >= 80);
      ring.classList.toggle('is-ok', d.hasFocus && d.score >= 50 && d.score < 80);
      ring.classList.toggle('is-none', !d.hasFocus);
      scoreEl.textContent = d.hasFocus ? d.score : '—';
      const bad = d.checks.filter(c => c.status === 'bad').length, ok = d.checks.filter(c => c.status === 'ok').length;
      summary.textContent = !d.hasFocus ? 'Puan için odak anahtar kelime girin' : (bad ? bad + ' sorun' : 'Sorun yok') + (ok ? ', ' + ok + ' iyileştirme' : '') + ' · ' + d.words + ' kelime';
      $('[data-seo-checks]', seoPanel).innerHTML = Object.entries(d.groups).map(([g, label]) => {
        const items = d.checks.filter(c => c.group === g);
        if (!items.length) return '';
        const nb = items.filter(c => c.status === 'bad').length, no = items.filter(c => c.status === 'ok').length;
        const open = nb > 0 ? ' open' : '';
        return `<details class="seo-group"${open}><summary>${esc(label)}<em class="${nb ? 'has-bad' : (no ? 'has-ok' : '')}">${nb ? nb + ' hata' : (no ? no + ' öneri' : '✓')}</em></summary>` +
          items.map(c => `<div class="seo-check ${c.status}"><i>${c.status === 'good' ? '✓' : (c.status === 'ok' ? '!' : '✕')}</i><span>${esc(c.msg)}</span></div>`).join('') + '</details>';
      }).join('');
      const site = (d.og.host || '').replace(/:\d+$/, '');
      $('[data-serp-site]', seoPanel).textContent = site;
      $('[data-serp-url]', seoPanel).textContent = d.serp.url;
      $('[data-serp-title]', seoPanel).textContent = d.serp.title.length > 60 ? d.serp.title.slice(0, 58) + '…' : d.serp.title;
      $('[data-serp-desc]', seoPanel).textContent = d.serp.desc.length > 160 ? d.serp.desc.slice(0, 157) + '…' : d.serp.desc;
      $('[data-og-host]', seoPanel).textContent = site;
      $('[data-og-title]', seoPanel).textContent = d.og.title;
      $('[data-og-desc]', seoPanel).textContent = d.og.desc;
      const img = $('[data-og-img]', seoPanel);
      img.style.backgroundImage = d.og.image ? `url("${d.og.image}")` : '';
      img.innerHTML = d.og.image ? '' : '<span>Görsel yok</span>';
    };
    const analyze = () => {
      $$('[data-rte]', form).forEach(syncRte);
      const fd = new FormData(form);
      fd.append('_kind', seoPanel.dataset.kind); fd.append('_id', seoPanel.dataset.id); fd.append('_collection', seoPanel.dataset.collection);
      const my = ++seq;
      fetch(seoPanel.dataset.url, { method: 'POST', body: fd, headers: { 'X-CSRF-Token': CSRF } })
        .then(r => r.ok ? r.json() : Promise.reject(r.status))
        .then(d => { if (my === seq) render(d); })
        .catch(() => { summary.textContent = 'Analiz şu an yapılamadı'; });
    };
    const schedule = () => { clearTimeout(timer); timer = setTimeout(analyze, 700); };
    form.addEventListener('input', schedule);
    form.addEventListener('change', schedule);
    const secs = $('#sections');
    if (secs) new MutationObserver(schedule).observe(secs, { childList: true });
    $$('[data-seo-tab]', seoPanel).forEach(b => b.addEventListener('click', () => {
      $$('[data-seo-tab]', seoPanel).forEach(x => x.classList.toggle('on', x === b));
      $$('[data-seo-pane]', seoPanel).forEach(p => p.hidden = p.dataset.seoPane !== b.dataset.seoTab);
    }));
    $$('[data-serp-mode]', seoPanel).forEach(b => b.addEventListener('click', () => {
      $$('[data-serp-mode]', seoPanel).forEach(x => x.classList.toggle('on', x === b));
      $('[data-serp]', seoPanel).className = 'serp-card serp-' + b.dataset.serpMode;
    }));
    analyze();
  }

  /* ---------- character counters (SEO title / description) ---------- */
  $$('[name="seo[title]"]').forEach(el => el.dataset.count = 60);
  $$('[name="seo[description]"]').forEach(el => el.dataset.count = 160);
  $$('[data-count]').forEach(el => {
    const max = +el.dataset.count, out = document.createElement('div');
    out.className = 'char-count';
    el.insertAdjacentElement('afterend', out);
    const upd = () => { const n = el.value.length; out.textContent = n + ' / ' + max; out.classList.toggle('warn', n > max * .9 && n <= max); out.classList.toggle('bad', n > max); };
    el.addEventListener('input', upd); upd();
  });

  /* ---------- media alt text (autosave) ---------- */
  $$('[data-alt]').forEach(inp => {
    let t = null, last = inp.value;
    const save = () => {
      if (inp.value === last) return;
      const fd = new FormData(); fd.append('alt', inp.value); fd.append('_csrf', CSRF);
      fetch(inp.dataset.alt, { method: 'POST', body: fd }).then(r => r.json()).then(() => {
        last = inp.value;
        const lab = inp.closest('.alt-field'); lab.classList.toggle('is-missing', !inp.value.trim()); lab.classList.add('saved');
        setTimeout(() => lab.classList.remove('saved'), 1200);
      });
    };
    inp.addEventListener('input', () => { clearTimeout(t); t = setTimeout(save, 800); });
    inp.addEventListener('blur', save);
  });

  /* ---------- media search ---------- */
  $('[data-media-search]')?.addEventListener('input', e => {
    const q = e.target.value.toLocaleLowerCase('tr').trim();
    $$('.media-item').forEach(m => m.hidden = q !== '' && !(m.dataset.searchText || '').includes(q));
  });

  /* ---------- image crop ---------- */
  const cropModal = $('#crop-modal');
  if (cropModal) {
    const img = $('[data-crop-img]', cropModal), box = $('[data-crop-box]', cropModal), info = $('[data-crop-info]', cropModal);
    let cur = null, ratio = 0, out = null, rect = { x: 0, y: 0, w: 0, h: 0 }, drag = null;
    const W = () => img.clientWidth, H = () => img.clientHeight;
    const clamp = () => {
      rect.w = Math.max(30, Math.min(rect.w, W())); rect.h = Math.max(30, Math.min(rect.h, H()));
      if (ratio) { if (rect.w / ratio > H()) rect.w = H() * ratio; rect.h = rect.w / ratio; }
      rect.x = Math.max(0, Math.min(rect.x, W() - rect.w)); rect.y = Math.max(0, Math.min(rect.y, H() - rect.h));
    };
    const draw = () => {
      clamp();
      Object.assign(box.style, { left: rect.x + 'px', top: rect.y + 'px', width: rect.w + 'px', height: rect.h + 'px' });
      const k = +cur.dataset.w / W();
      const cw = Math.round(rect.w * k), ch = Math.round(rect.h * k);
      const ow = out ? +out.split('x')[0] : 0;
      info.textContent = cw + ' × ' + ch + ' px' + (out ? (cw >= ow ? ' → ' + out.replace('x', ' × ') + ' px olarak kaydedilir' : ' (görsel ' + ow + ' px için küçük; büyütülmeden kaydedilir)') : '');
    };
    const reset = () => { rect.w = W() * .8; rect.h = ratio ? rect.w / ratio : H() * .8; rect.x = (W() - rect.w) / 2; rect.y = (H() - rect.h) / 2; draw(); };
    document.addEventListener('click', e => {
      const b = e.target.closest('[data-crop]');
      if (!b) return;
      cur = b; img.onload = () => { reset(); }; img.src = b.dataset.src; cropModal.hidden = false;
    });
    $$('[data-ratio]', cropModal).forEach(btn => btn.addEventListener('click', () => {
      $$('[data-ratio]', cropModal).forEach(x => x.classList.toggle('on', x === btn));
      ratio = +btn.dataset.ratio; out = btn.dataset.out || null; reset();
    }));
    box.addEventListener('pointerdown', e => {
      e.preventDefault(); box.setPointerCapture(e.pointerId);
      drag = { h: e.target.dataset.h || 'move', sx: e.clientX, sy: e.clientY, r: { ...rect } };
    });
    box.addEventListener('pointermove', e => {
      if (!drag) return;
      const dx = e.clientX - drag.sx, dy = e.clientY - drag.sy, r = drag.r;
      if (drag.h === 'move') { rect.x = r.x + dx; rect.y = r.y + dy; }
      else {
        let nw = r.w + (drag.h.includes('e') ? dx : -dx);
        let nh = ratio ? nw / ratio : r.h + (drag.h.includes('s') ? dy : -dy);
        rect.w = nw; rect.h = nh;
        rect.x = drag.h.includes('w') ? r.x + (r.w - nw) : r.x;
        rect.y = drag.h.includes('n') ? r.y + (r.h - nh) : r.y;
      }
      draw();
    });
    box.addEventListener('pointerup', () => { drag = null; });
    $('[data-crop-save]', cropModal).addEventListener('click', e => {
      const k = +cur.dataset.w / W(), fd = new FormData();
      fd.append('x', Math.round(rect.x * k)); fd.append('y', Math.round(rect.y * k));
      fd.append('w', Math.round(rect.w * k)); fd.append('h', Math.round(rect.h * k));
      if (out) { const [ow, oh] = out.split('x'); fd.append('out_w', ow); fd.append('out_h', oh); }
      fd.append('_csrf', CSRF);
      e.target.disabled = true;
      fetch(cur.dataset.crop, { method: 'POST', body: fd }).then(r => r.json()).then(d => {
        if (d.ok) location.reload(); else { alert(d.error || 'Kırpılamadı'); e.target.disabled = false; }
      });
    });
  }

  /* ---------- copy ---------- */
  document.addEventListener('click', e => {
    const c = e.target.closest('[data-copy]');
    if (!c) return;
    navigator.clipboard?.writeText(c.dataset.copy);
    const old = c.textContent; c.textContent = 'Kopyalandı ✓'; setTimeout(() => c.textContent = old, 1200);
  });

  /* ---------- background update check (at most every 12 h, never blocks the page) ---------- */
  const upd = document.body.dataset.updateCheck;
  if (upd) {
    const fd = new FormData(); fd.append('_csrf', CSRF);
    fetch(upd, { method: 'POST', body: fd, headers: { Accept: 'application/json' } }).then(r => r.json()).then(d => {
      const link = $('[data-update-link]');
      if (d.available && link && !$('.count', link)) link.insertAdjacentHTML('beforeend', ' <span class="count">1</span>');
    }).catch(() => {});
  }
})();
