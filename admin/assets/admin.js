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

  /* ---------- character counters (SEO title / description) ---------- */
  $$('[data-count]').forEach(el => {
    const max = +el.dataset.count, out = document.createElement('div');
    out.className = 'char-count';
    el.insertAdjacentElement('afterend', out);
    const upd = () => { const n = el.value.length; out.textContent = n + ' / ' + max; out.classList.toggle('warn', n > max * .9 && n <= max); out.classList.toggle('bad', n > max); };
    el.addEventListener('input', upd); upd();
  });

  /* ---------- copy ---------- */
  document.addEventListener('click', e => {
    const c = e.target.closest('[data-copy]');
    if (!c) return;
    navigator.clipboard?.writeText(c.dataset.copy);
    const old = c.textContent; c.textContent = 'Kopyalandı ✓'; setTimeout(() => c.textContent = old, 1200);
  });
})();
