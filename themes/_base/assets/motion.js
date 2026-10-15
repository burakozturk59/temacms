/* Scroll motion (Ayarlar → Hareket). CSS scroll timelines drive the effects where the browser supports them;
   otherwise this file writes the same progress values with IntersectionObserver + requestAnimationFrame.
   Nothing moves until html.mo-on is set here, so if anything fails the page stays static and fully visible. */
(() => {
  const root = document.documentElement, body = document.body;
  if (!body || body.classList.contains('motion-off')) return;
  if (!('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
  const css = (el, name) => getComputedStyle(el).getPropertyValue(name).trim();
  const rich = body.classList.contains('motion-rich');
  const native = !!(window.CSS && CSS.supports('animation-timeline: view()') && CSS.supports('animation-range: entry 0% cover 50%'));
  const desktop = matchMedia('(min-width: 861px)');
  const safe = (name, fn) => { try { fn(); } catch (err) { console.warn('[motion] ' + name, err); } };

  root.classList.add('mo-on', native ? 'mo-native' : 'mo-fallback');

  /* per-frame jobs, run only while their element is near the viewport */
  const jobs = new Set(), byEl = new Map();
  let raf = 0;
  const run = () => { raf = 0; jobs.forEach(fn => fn()); };
  const kick = () => { if (!raf) raf = requestAnimationFrame(run); };
  const near = new IntersectionObserver(entries => entries.forEach(en => {
    (byEl.get(en.target) || []).forEach(fn => {
      if (en.isIntersecting) { jobs.add(fn); kick(); } else { jobs.delete(fn); fn(); } // settle on the final state when leaving
    });
  }), { rootMargin: '25% 0px' });
  const onFrame = (el, fn) => {
    if (!byEl.has(el)) { byEl.set(el, []); near.observe(el); }
    byEl.get(el).push(fn);
  };
  addEventListener('scroll', kick, { passive: true });
  addEventListener('resize', kick, { passive: true });

  // "cover 12% cover 52%" -> [0.12, 0.52] for the fallback maths
  const coverRange = (el, name, def) => {
    const m = css(el, name).match(/cover\s+([\d.]+)%\s+cover\s+([\d.]+)%/);
    return m ? [m[1] / 100, m[2] / 100] : def;
  };

  /* ---------- hero recedes ---------- */
  safe('hero', () => {
    const hero = document.querySelector('main > .hero:first-child');
    if (!hero || native) return;
    const range = parseFloat(css(hero, '--m-hero-range')) || 0.85;
    onFrame(hero, () => hero.style.setProperty('--hero-p', clamp(scrollY / (innerHeight * range)).toFixed(4)));
  });

  /* ---------- image curtains ---------- */
  safe('curtain', () => {
    const sel = ['.split-media .img-main'];
    if (rich) sel.push('.gallery-item img', '.feature-img img', '.card-img img', '.member-photo img');
    const els = $$(sel.join(','));
    els.forEach(el => el.classList.add('mo-clip'));
    if (native) return;
    const io = new IntersectionObserver(entries => entries.forEach(en => {
      if (en.isIntersecting) { en.target.classList.add('mo-in'); io.unobserve(en.target); }
    }), { rootMargin: '0px 0px -12% 0px' });
    els.forEach(el => io.observe(el));
  });

  /* ---------- text that fills word by word ---------- */
  safe('textfill', () => {
    if (native) return;
    $$('.tf-text').forEach(el => {
      const [a, b] = coverRange(el, '--m-tf-range', [0.12, 0.52]);
      onFrame(el, () => {
        const r = el.getBoundingClientRect(), cover = (innerHeight - r.top) / (innerHeight + r.height);
        el.style.setProperty('--tf-p', clamp((cover - a) / (b - a)).toFixed(4));
      });
    });
  });

  /* ---------- pinned story: the step crossing the middle of the screen wins ---------- */
  $$('[data-story]').forEach(sec => safe('story', () => {
    const steps = $$('.story-step', sec), imgs = $$('.story-img', sec), now = sec.querySelector('[data-story-now]');
    if (!steps.length || !imgs.length) return;
    const set = i => {
      const frame = steps[i].dataset.frame;
      steps.forEach((st, k) => st.classList.toggle('is-active', k === i));
      imgs.forEach(im => im.classList.toggle('is-active', im.dataset.frame === frame));
      sec.style.setProperty('--st-i', i);
      if (now) now.textContent = String(i + 1).padStart(2, '0');
    };
    const io = new IntersectionObserver(entries => entries.forEach(en => {
      if (en.isIntersecting) set(steps.indexOf(en.target));
    }), { rootMargin: '-48% 0px -48% 0px' });
    steps.forEach(st => io.observe(st));
    sec.classList.add('st-on');
  }));

  /* ---------- horizontal gallery: vertical scroll moves the cards sideways ---------- */
  $$('[data-hscroll]').forEach(sec => safe('hscroll', () => {
    const track = sec.querySelector('[data-hs-track]');
    if (!track) return;
    sec.classList.add('hs-on');
    const measure = () => {
      const dist = desktop.matches ? Math.max(0, track.scrollWidth - sec.clientWidth) : 0;
      sec.style.setProperty('--hs-dist', Math.round(dist) + 'px');
    };
    measure();
    if ('ResizeObserver' in window) new ResizeObserver(measure).observe(track);
    else addEventListener('resize', measure, { passive: true });
    desktop.addEventListener?.('change', measure);
    if (!native) onFrame(sec, () => {
      const r = sec.getBoundingClientRect(), len = r.height - innerHeight;
      sec.style.setProperty('--hs-p', len > 0 ? clamp(-r.top / len).toFixed(4) : '0');
    });
  }));

  /* ---------- the page deepens while a dark section fills the screen ---------- */
  safe('veil', () => {
    const darks = $$('main > .bg-dark');
    if (!darks.length) return;
    const veil = document.createElement('div');
    veil.className = 'mo-veil';
    veil.setAttribute('aria-hidden', 'true');
    body.prepend(veil);
    let shown = -1;
    const update = () => {
      const h = innerHeight;
      let cover = 0;
      darks.forEach(d => {
        const r = d.getBoundingClientRect();
        cover += Math.max(0, Math.min(h, r.bottom) - Math.max(0, r.top)) / h; // adjacent dark sections add up
      });
      const o = clamp((cover - 0.5) / 0.4);
      if (Math.abs(o - shown) > 0.004) { veil.style.opacity = o.toFixed(3); shown = o; }
    };
    darks.forEach(d => onFrame(d, () => update()));
  });

  /* ---------- marquee speed follows scroll speed ---------- */
  safe('marquee', () => {
    const items = $$('.marquee .marquee-track').map(t => ({ t, a: t.getAnimations ? t.getAnimations()[0] : null })).filter(x => x.a);
    if (!items.length) return;
    const visible = new Set();
    let lastY = scrollY, lastT = 0, rate = 1, loop = 0;
    const step = now => {
      const dt = lastT ? Math.max(8, now - lastT) : 16, v = (scrollY - lastY) / dt; // px per ms
      lastY = scrollY; lastT = now;
      const boost = Math.min(Math.abs(v) * 2.4, rich ? 6 : 3.5);
      const target = (rich && v < -0.05 ? -1 : 1) * (1 + boost);
      rate += (target - rate) * (Math.abs(target) > Math.abs(rate) ? 0.22 : 0.05);
      const r = Math.round(rate * 100) / 100;
      items.forEach(x => { if (visible.has(x.t) && x.a.playbackRate !== r) x.a.playbackRate = r; });
      loop = visible.size || Math.abs(rate - 1) > 0.01 ? requestAnimationFrame(step) : 0;
    };
    const io = new IntersectionObserver(entries => entries.forEach(en => {
      en.isIntersecting ? visible.add(en.target) : visible.delete(en.target);
      if (visible.size && !loop) { lastT = 0; lastY = scrollY; loop = requestAnimationFrame(step); }
    }));
    items.forEach(x => io.observe(x.t));
  });

  /* ---------- optional inertia for mouse wheels (off by default) ---------- */
  safe('inertia', () => {
    if (!body.classList.contains('motion-inertia') || !matchMedia('(hover: hover) and (pointer: fine)').matches) return;
    const ease = parseFloat(css(body, '--m-inertia')) || 0.1;
    let target = scrollY, cur = scrollY, running = false;
    const max = () => root.scrollHeight - innerHeight;
    const scrollsItself = el => {
      for (; el && el !== body && el !== root; el = el.parentElement) {
        if (el.scrollHeight > el.clientHeight && /(auto|scroll)/.test(getComputedStyle(el).overflowY)) return true;
      }
      return false;
    };
    const tick = () => {
      cur += (target - cur) * ease;
      if (Math.abs(target - cur) < 0.5) { cur = target; running = false; }
      window.scrollTo({ top: cur, behavior: 'instant' });
      if (running) requestAnimationFrame(tick);
    };
    addEventListener('wheel', e => {
      if (e.ctrlKey || e.defaultPrevented || Math.abs(e.deltaX) > Math.abs(e.deltaY)) return;
      if (root.classList.contains('sheet-lock') || document.querySelector('.lightbox') || scrollsItself(e.target)) return;
      e.preventDefault();
      if (!running) target = cur = scrollY;
      const d = e.deltaMode === 1 ? e.deltaY * 16 : e.deltaMode === 2 ? e.deltaY * innerHeight : e.deltaY;
      target = clamp(target + d, 0, max());
      if (!running) { running = true; requestAnimationFrame(tick); }
    }, { passive: false });
    // keyboard, scrollbar and anchor links scroll natively; follow them
    addEventListener('scroll', () => { if (!running) target = cur = scrollY; }, { passive: true });
  });

  kick();
})();
