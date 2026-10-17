(() => {
  const root = document.documentElement;
  root.classList.add('js');
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches || document.body.classList.contains('motion-off');

  // sticky header state
  const header = document.querySelector('[data-header]');
  const onScroll = () => header && header.classList.toggle('scrolled', window.scrollY > 10);
  window.addEventListener('scroll', onScroll, { passive: true }); onScroll();

  // classic mobile nav (when the app shell is disabled)
  const toggle = document.querySelector('[data-nav-toggle]');
  const nav = document.getElementById('site-nav');
  if (toggle && nav) {
    toggle.addEventListener('click', () => {
      const open = nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', open);
      document.body.style.overflow = open ? 'hidden' : '';
    });
    nav.addEventListener('click', e => { if (e.target.closest('a')) { nav.classList.remove('open'); document.body.style.overflow = ''; } });
  }

  /* ---------- hero intro: split the title into words ---------- */
  const firstHero = document.querySelector('main > .hero:first-child');
  if (firstHero && !reduce) {
    const title = firstHero.querySelector('.hero-title');
    const content = firstHero.querySelector('.hero-content');
    if (title && !title.querySelector('.w')) {
      // wrap every word (and highlighted <em> as one unit) so they can blur in one by one
      title.setAttribute('aria-label', title.textContent.replace(/\s+/g, ' ').trim());
      const frag = document.createDocumentFragment();
      let i = 0;
      const word = node => {
        const sp = document.createElement('span');
        sp.className = 'w'; sp.setAttribute('aria-hidden', 'true'); sp.style.setProperty('--i', i++);
        sp.appendChild(node); frag.appendChild(sp); frag.appendChild(document.createTextNode(' '));
      };
      [...title.childNodes].forEach(n => {
        if (n.nodeType === 3) n.textContent.split(/\s+/).filter(Boolean).forEach(w => word(document.createTextNode(w)));
        else word(n.cloneNode(true));
      });
      title.replaceChildren(frag);
    }
    if (content) {
      content.classList.add('hero-intro');
      [...content.children].forEach((el, i) => el.style.setProperty('--n', i));
    }
    firstHero.querySelector('.hero-media')?.classList.add('hero-intro-media');
  }
  root.classList.remove('intro-pending');

  /* ---------- scroll reveal with per-group stagger ---------- */
  const els = $$('.reveal');
  const stagger = el => {
    const sibs = [...el.parentElement.children].filter(c => c.classList.contains('reveal'));
    return Math.min(sibs.indexOf(el), 6) * 80;
  };
  if ('IntersectionObserver' in window && !reduce) {
    const io = new IntersectionObserver(entries => entries.forEach(en => {
      if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); }
    }), { rootMargin: '0px 0px -10% 0px', threshold: 0.05 });
    els.forEach(el => { el.style.setProperty('--d', stagger(el) + 'ms'); io.observe(el); });
  } else els.forEach(el => el.classList.add('in'));
  root.classList.add('js-ready');

  /* ---------- number tickers ("15.000+", "%98", "4.9", "20+") ---------- */
  const counters = $$('[data-count]');
  const parse = txt => {
    const m = txt.match(/^(\D*)([\d.,]+)(.*)$/);
    if (!m) return null;
    const raw = m[2];
    const thousands = /^\d{1,3}(\.\d{3})+$/.test(raw);
    const value = thousands ? parseInt(raw.replace(/\./g, ''), 10) : parseFloat(raw.replace(',', '.'));
    const decimals = !thousands && /[.,]\d+$/.test(raw) ? raw.split(/[.,]/)[1].length : 0;
    if (isNaN(value) || (!m[1] && !m[3] && value >= 1900 && value <= 2100)) return null; // years stay as they are
    return { pre: m[1], value, post: m[3], decimals, sep: raw.includes(',') ? ',' : '.' };
  };
  const fmt = (n, c) => c.decimals ? n.toFixed(c.decimals).replace('.', c.sep) : Math.round(n).toLocaleString('tr-TR');
  if (counters.length && 'IntersectionObserver' in window && !reduce && !root.classList.contains('is-live-preview')) {
    const cio = new IntersectionObserver(entries => entries.forEach(en => {
      if (!en.isIntersecting) return;
      cio.unobserve(en.target);
      const el = en.target, c = parse(el.textContent.trim());
      if (!c) return;
      const final = el.textContent, t0 = performance.now(), dur = 1600;
      const tick = now => {
        const p = Math.min(1, (now - t0) / dur), eased = 1 - Math.pow(1 - p, 4);
        el.textContent = c.pre + fmt(c.value * eased, c) + c.post;
        if (p < 1) requestAnimationFrame(tick); else el.textContent = final;
      };
      requestAnimationFrame(tick);
    }), { threshold: 0.6 });
    counters.forEach(el => cio.observe(el));
  }

  /* ---------- pointer spotlight on cards ---------- */
  if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
    $$('.features-cards .feature, .testimonial, .plan, .step, .info-row, .contact-form').forEach(el => el.classList.add('spot'));
    document.addEventListener('pointermove', e => {
      const el = e.target.closest?.('.spot');
      if (!el) return;
      const r = el.getBoundingClientRect();
      el.style.setProperty('--mx', (e.clientX - r.left) + 'px');
      el.style.setProperty('--my', (e.clientY - r.top) + 'px');
    }, { passive: true });
  }

  /* ---------- soft fade-in for lazy images ---------- */
  $$('img[loading="lazy"]').forEach(img => {
    if (img.complete && img.naturalWidth) return;
    img.classList.add('lazy-fade');
    const done = () => img.classList.add('loaded');
    img.addEventListener('load', done, { once: true });
    img.addEventListener('error', done, { once: true });
  });

  // collection category filter
  $$('[data-filter]').forEach(bar => {
    const grid = bar.parentElement.querySelector('[data-filter-items]');
    bar.addEventListener('click', e => {
      const b = e.target.closest('button'); if (!b) return;
      $$('button', bar).forEach(x => x.classList.toggle('active', x === b));
      $$('[data-cat]', grid).forEach(it => {
        const show = b.dataset.cat === '' || it.dataset.cat === b.dataset.cat;
        it.hidden = !show;
        if (show && !reduce) it.animate([{ opacity: 0, transform: 'translateY(8px)' }, { opacity: 1, transform: 'none' }], { duration: 400, easing: 'cubic-bezier(.2,.7,.2,1)' });
      });
    });
  });

  // price list tabs
  $$('[data-tabs-menu]').forEach(bar => {
    const wrap = bar.parentElement;
    bar.addEventListener('click', e => {
      const b = e.target.closest('button'); if (!b) return;
      $$('button', bar).forEach(x => x.classList.toggle('active', x === b));
      $$('[data-tab-panel]', wrap).forEach(p => {
        p.hidden = p.dataset.tabPanel !== b.dataset.tab;
        if (!p.hidden) $$('.reveal', p).forEach(r => { r.style.setProperty('--d', '0ms'); r.classList.add('in'); });
      });
    });
  });

  /* ---------- lightbox with previous / next ---------- */
  document.addEventListener('click', e => {
    const a = e.target.closest('[data-lightbox]');
    if (!a) return;
    e.preventDefault();
    const group = [...a.closest('.gallery-grid, body').querySelectorAll('[data-lightbox]')];
    let i = group.indexOf(a);
    const box = document.createElement('div');
    box.className = 'lightbox';
    box.setAttribute('role', 'dialog');
    box.innerHTML = '<img alt=""><p class="lightbox-cap"></p>' + (group.length > 1 ? '<button class="lightbox-nav lightbox-prev" aria-label="Önceki">‹</button><button class="lightbox-nav lightbox-next" aria-label="Sonraki">›</button>' : '');
    const img = box.querySelector('img'), cap = box.querySelector('.lightbox-cap');
    const show = n => {
      i = (n + group.length) % group.length;
      img.src = group[i].getAttribute('href');
      img.alt = cap.textContent = group[i].querySelector('img')?.alt || '';
      img.style.animation = 'none'; img.offsetHeight; img.style.animation = '';
    };
    const close = () => { box.remove(); document.removeEventListener('keydown', keys); };
    const keys = ev => { if (ev.key === 'Escape') close(); if (ev.key === 'ArrowRight') show(i + 1); if (ev.key === 'ArrowLeft') show(i - 1); };
    box.addEventListener('click', ev => {
      if (ev.target.closest('.lightbox-prev')) show(i - 1);
      else if (ev.target.closest('.lightbox-next')) show(i + 1);
      else close();
    });
    document.addEventListener('keydown', keys);
    show(i);
    document.body.appendChild(box);
  });

  /* ---------- AJAX forms with inline validation (falls back to normal POST) ---------- */
  $$('form[data-ajax-form]').forEach(form => {
    const status = form.querySelector('[data-form-status]');
    const btn = form.querySelector('[type=submit]');
    const setErr = (name, msg) => {
      const el = form.elements[name];
      if (!el) return;
      const field = (el.length && !el.tagName ? el[0] : el);
      field.setAttribute('aria-invalid', msg ? 'true' : 'false');
      const box = field.closest('.ff');
      const out = box && box.querySelector('.ff-err');
      if (out) out.textContent = msg || '';
      box && box.classList.toggle('has-err', !!msg);
    };
    const validate = () => {
      const errs = {};
      const v = n => (form.elements[n] ? String(form.elements[n].value || '').trim() : '');
      if (form.elements.name && !v('name')) errs.name = 'Adınızı yazın.';
      const email = v('email'), phone = v('phone');
      if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) errs.email = 'Geçerli bir e-posta adresi yazın.';
      if (phone && phone.replace(/\D/g, '').length < 10) errs.phone = 'Telefon numarası eksik görünüyor.';
      if (!email && !phone) errs.phone = 'Telefon veya e-postadan en az birini yazın.';
      if (form.elements.message && form.elements.message.required && !v('message')) errs.message = 'Mesajınızı yazın.';
      if (form.elements.date && !v('date')) errs.date = 'Bir tarih seçin.';
      if (form.elements.time && !v('time')) errs.time = 'Bir saat seçin.';
      if (form.elements.guests && !(+v('guests') >= 1)) errs.guests = 'Kişi sayısını yazın.';
      if (form.elements.consent && !form.elements.consent.checked) errs.consent = 'Devam etmek için onay kutusunu işaretleyin.';
      return errs;
    };
    const show = (errs) => {
      ['name', 'email', 'phone', 'message', 'date', 'time', 'guests', 'consent'].forEach(n => setErr(n, errs[n]));
      const first = Object.keys(errs)[0];
      if (first && form.elements[first]) form.elements[first].focus({ preventScroll: false });
    };
    form.addEventListener('input', e => { if (e.target.name && e.target.getAttribute('aria-invalid') === 'true') setErr(e.target.name, validate()[e.target.name]); });

    // booking: the time field lists only the free slots of the chosen day (plain time input without JS)
    const slotsUrl = form.dataset.slots;
    if (slotsUrl && form.elements.date && form.elements.time && window.fetch) {
      const loadSlots = () => {
        const date = form.elements.date.value;
        const cur = form.elements.time;
        if (!date) return;
        fetch(slotsUrl + (slotsUrl.includes('?') ? '&' : '?') + 'date=' + encodeURIComponent(date), { headers: { 'Accept': 'application/json' } })
          .then(r => r.json()).then(d => {
            if (!d.managed) return;
            const sel = document.createElement('select');
            sel.id = cur.id; sel.name = 'time'; sel.required = true;
            sel.setAttribute('aria-describedby', cur.getAttribute('aria-describedby') || '');
            const free = (d.slots || []).filter(s => s.available);
            sel.innerHTML = '<option value="">' + (free.length ? 'Saat seçin' : (d.slots && d.slots.length ? 'Bu gün dolu' : 'Bu gün kapalı')) + '</option>'
              + (d.slots || []).map(s => '<option value="' + s.time + '"' + (s.available ? '' : ' disabled') + '>' + s.time + (s.available ? '' : ' · dolu') + '</option>').join('');
            if (cur.value && free.some(s => s.time === cur.value)) sel.value = cur.value;
            cur.replaceWith(sel);
            setErr('time', free.length ? '' : 'Bu tarihte boş saat yok, başka bir gün seçin.');
          }).catch(() => {});
      };
      form.elements.date.addEventListener('change', loadSlots);
      if (form.elements.date.value) loadSlots();
    }
    form.addEventListener('submit', e => {
      if (!window.fetch) return;
      e.preventDefault();
      const errs = validate();
      if (Object.keys(errs).length) { show(errs); return; }
      btn.disabled = true; form.classList.add('is-sending');
      fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json' } })
        .then(r => r.json().catch(() => ({ ok: false, message: 'Bir sorun oluştu, lütfen tekrar deneyin.' })))
        .then(d => {
          if (d.ok) {
            form.classList.add('is-sent');
            form.innerHTML = '<div class="form-done" role="status"><span class="form-done-icon">✓</span><h3>Teşekkürler!</h3><p>' + d.message + '</p></div>';
            form.scrollIntoView({ block: 'center', behavior: reduce ? 'auto' : 'smooth' });
            return;
          }
          status.hidden = false; status.className = 'form-alert form-error'; status.textContent = d.message;
          show(d.errors || {});
        })
        .catch(() => { status.hidden = false; status.className = 'form-alert form-error'; status.textContent = 'Bağlantı hatası, lütfen tekrar deneyin.'; })
        .finally(() => { btn.disabled = false; form.classList.remove('is-sending'); });
    });
  });

  // dark / light toggle (Görünüm > Koyu mod: ziyaretçi seçsin)
  const sch = document.querySelector('[data-scheme-toggle]');
  if (sch) {
    const isDark = () => root.dataset.scheme ? root.dataset.scheme === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches;
    const sync = () => sch.setAttribute('aria-pressed', isDark() ? 'true' : 'false');
    sch.addEventListener('click', () => {
      root.dataset.scheme = isDark() ? 'light' : 'dark';
      try { localStorage.setItem('tp-scheme', root.dataset.scheme); } catch (e) {}
      sync();
    });
    sync();
  }

  // back to top
  const top = document.querySelector('[data-to-top]');
  if (top) {
    const t = () => { top.hidden = window.scrollY < 900; };
    window.addEventListener('scroll', t, { passive: true }); t();
    top.addEventListener('click', () => { window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' }); document.querySelector('.skip')?.focus({ preventScroll: true }); });
  }

  // scroll to contact form after submit
  if (/[?&]form=/.test(location.search)) document.getElementById('iletisim-formu')?.scrollIntoView();
})();
