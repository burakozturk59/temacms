/* App-style mobile behaviour: bottom sheet, hide-on-scroll app bar, carousel dots. */
(() => {
  const mq = window.matchMedia('(max-width: 860px)');
  const root = document.documentElement;
  const header = document.querySelector('[data-header]');
  const sheet = document.getElementById('app-sheet');

  /* ---------- bottom sheet ---------- */
  let lastFocus = null;
  function openSheet() {
    if (!sheet) return;
    lastFocus = document.activeElement;
    sheet.hidden = false;
    root.classList.add('sheet-lock');
    requestAnimationFrame(() => requestAnimationFrame(() => sheet.classList.add('open')));
    sheet.querySelector('.sheet-x')?.focus({ preventScroll: true });
  }
  function closeSheet() {
    if (!sheet || sheet.hidden) return;
    sheet.classList.remove('open');
    root.classList.remove('sheet-lock');
    const panel = sheet.querySelector('[data-sheet-panel]');
    panel.style.transform = '';
    setTimeout(() => { sheet.hidden = true; }, 380);
    lastFocus?.focus?.({ preventScroll: true });
  }
  document.addEventListener('click', e => {
    if (e.target.closest('[data-sheet-open]')) { e.preventDefault(); openSheet(); }
    else if (e.target.closest('[data-sheet-close]')) closeSheet();
    else if (sheet && e.target.closest('.sheet-links a')) closeSheet();
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') closeSheet(); });

  // drag down to dismiss
  if (sheet) {
    const panel = sheet.querySelector('[data-sheet-panel]');
    let startY = 0, dy = 0, dragging = false;
    panel.addEventListener('touchstart', e => {
      const onGrip = e.target.closest('[data-sheet-grip]');
      if (!onGrip && panel.scrollTop > 0) return;
      dragging = true; startY = e.touches[0].clientY; dy = 0;
    }, { passive: true });
    panel.addEventListener('touchmove', e => {
      if (!dragging) return;
      dy = Math.max(0, e.touches[0].clientY - startY);
      if (dy > 0) { sheet.classList.add('dragging'); panel.style.transform = `translateY(${dy}px)`; }
    }, { passive: true });
    panel.addEventListener('touchend', () => {
      if (!dragging) return;
      dragging = false;
      sheet.classList.remove('dragging');
      if (dy > 110) closeSheet(); else panel.style.transform = '';
    });
  }

  /* ---------- hide app bar when scrolling down ---------- */
  if (header && document.body.classList.contains('has-app')) {
    let lastY = window.scrollY, ticking = false;
    window.addEventListener('scroll', () => {
      if (ticking) return;
      ticking = true;
      requestAnimationFrame(() => {
        const y = window.scrollY;
        const hide = mq.matches && y > 120 && y > lastY + 4;
        const show = y < lastY - 4 || y < 120;
        if (hide) { header.classList.add('is-hidden'); root.classList.add('hdr-hidden'); }
        else if (show) { header.classList.remove('is-hidden'); root.classList.remove('hdr-hidden'); }
        lastY = y; ticking = false;
      });
    }, { passive: true });
  }

  /* ---------- carousel dots ---------- */
  const carousels = '.m-carousel, .testimonials .card-grid, .team .card-grid, .features-cards .card-grid, .pricing .card-grid, .steps-grid';
  function setupDots() {
    document.querySelectorAll(carousels).forEach(track => {
      if (track.dataset.dots || track.children.length < 2) return;
      track.dataset.dots = '1';
      const dots = document.createElement('div');
      dots.className = 'carousel-dots';
      dots.setAttribute('aria-hidden', 'true');
      [...track.children].forEach((_, i) => dots.appendChild(Object.assign(document.createElement('i'), { className: i ? '' : 'on' })));
      track.after(dots);
      track.addEventListener('scroll', () => {
        const w = track.firstElementChild.getBoundingClientRect().width + 14;
        const i = Math.round(track.scrollLeft / w);
        [...dots.children].forEach((d, j) => d.classList.toggle('on', j === Math.min(i, dots.children.length - 1)));
      }, { passive: true });
    });
  }
  const toggleDots = () => document.querySelectorAll('.carousel-dots').forEach(d => d.hidden = !mq.matches);
  if (mq.matches) setupDots();
  mq.addEventListener('change', () => { if (mq.matches) setupDots(); toggleDots(); if (!mq.matches) closeSheet(); });
})();
