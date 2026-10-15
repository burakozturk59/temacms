(() => {
  document.documentElement.classList.add('js');
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  // sticky header shadow
  const header = document.querySelector('[data-header]');
  const onScroll = () => header && header.classList.toggle('scrolled', window.scrollY > 10);
  window.addEventListener('scroll', onScroll, { passive: true }); onScroll();

  // mobile nav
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

  // reveal on scroll
  const els = $$('.reveal');
  if ('IntersectionObserver' in window) {
    const io = new IntersectionObserver(entries => entries.forEach(en => {
      if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); }
    }), { rootMargin: '0px 0px -8% 0px' });
    const vh = window.innerHeight;
    els.forEach((el, i) => {
      // elements already on screen at load are shown immediately (no flash of hidden content)
      if (el.getBoundingClientRect().top < vh) { el.classList.add('in'); return; }
      el.style.transitionDelay = (i % 4) * 70 + 'ms';
      io.observe(el);
    });
  } else els.forEach(el => el.classList.add('in'));

  // collection category filter
  $$('[data-filter]').forEach(bar => {
    const grid = bar.parentElement.querySelector('[data-filter-items]');
    bar.addEventListener('click', e => {
      const b = e.target.closest('button'); if (!b) return;
      $$('button', bar).forEach(x => x.classList.toggle('active', x === b));
      $$('[data-cat]', grid).forEach(it => it.hidden = b.dataset.cat !== '' && it.dataset.cat !== b.dataset.cat);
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
        if (!p.hidden) $$('.reveal', p).forEach(r => r.classList.add('in'));
      });
    });
  });

  // lightbox
  document.addEventListener('click', e => {
    const a = e.target.closest('[data-lightbox]');
    if (!a) return;
    e.preventDefault();
    const box = document.createElement('div');
    box.className = 'lightbox';
    box.innerHTML = `<img src="${a.getAttribute('href')}" alt="">`;
    box.addEventListener('click', () => box.remove());
    document.addEventListener('keydown', function esc(ev) { if (ev.key === 'Escape') { box.remove(); document.removeEventListener('keydown', esc); } });
    document.body.appendChild(box);
  });

  // scroll to contact form after submit
  if (/[?&]form=/.test(location.search)) document.getElementById('iletisim-formu')?.scrollIntoView();
})();
