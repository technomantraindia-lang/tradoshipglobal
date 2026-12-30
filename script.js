(() => {
  const $ = (s) => document.querySelector(s);
  const $$ = (s) => [...document.querySelectorAll(s)];
  const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Scroll progress and header shadow
  const navbar = $('#navbar');
  const progress = $('#scrollProgress');
  const onScroll = () => {
    const max = document.documentElement.scrollHeight - innerHeight;
    progress.style.transform = `scaleX(${max > 0 ? scrollY / max : 0})`;
    navbar.classList.toggle('scrolled', scrollY > 8);
  };
  addEventListener('scroll', onScroll, { passive: true });
  addEventListener('resize', onScroll);
  onScroll();

  // Mobile menu
  const toggle = $('#mobileToggle');
  const nav = $('#navLinks');
  const setMenu = (open) => {
    nav.classList.toggle('open', open);
    toggle.setAttribute('aria-expanded', open);
  };
  toggle.addEventListener('click', () => setMenu(!nav.classList.contains('open')));
  nav.addEventListener('click', (e) => { if (e.target.closest('a')) setMenu(false); });
  addEventListener('keydown', (e) => { if (e.key === 'Escape') setMenu(false); });

  // Reveal on scroll, staggered inside lists and grids
  $$('.bento, .why-list ul').forEach((group) => {
    [...group.children].forEach((el, i) => el.style.setProperty('--d', `${(i % 4) * 0.08}s`));
  });
  const revealObserver = new IntersectionObserver((entries) => {
    entries.forEach((en) => {
      if (!en.isIntersecting) return;
      en.target.classList.add('visible');
      revealObserver.unobserve(en.target);
    });
  }, { threshold: 0.12 });
  $$('.reveal, .reveal-cargo').forEach((el) => revealObserver.observe(el));

  // Banner video pause / play
  const video = $('#heroVideo');
  const videoToggle = $('#videoToggle');
  const syncVideo = () => {
    videoToggle.classList.toggle('paused', video.paused);
    videoToggle.setAttribute('aria-label', video.paused ? 'Play video' : 'Pause video');
  };
  videoToggle?.addEventListener('click', () => (video.paused ? video.play().catch(() => {}) : video.pause()));
  if (video) {
    video.addEventListener('play', syncVideo);
    video.addEventListener('pause', syncVideo);
    if (calm) video.pause();
    syncVideo();
  }

  // Second and third copies keep the ticker seamless on wide screens
  const track = $('#tickerTrack');
  if (track) for (let i = 0; i < 3; i++) track.append(track.firstElementChild.cloneNode(true));

  // Every "enquire" button and region leads to the one form, already filled in
  const form = $('#enquiryForm');
  const goToForm = () => {
    form.classList.add('visible');
    form.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'center' });
    $('#buyerName').focus({ preventScroll: true });
  };
  $$('[data-enquire]').forEach((btn) => btn.addEventListener('click', () => {
    if (!form) { location.href = `contact.html?category=${encodeURIComponent(btn.dataset.enquire)}`; return; }
    $('#buyerCategory').value = btn.dataset.enquire;
    form.dispatchEvent(new Event('input'));
    goToForm();
  }));
  // Pre-fill from a link such as contact.html?market=Europe
  if (form) {
    const query = new URLSearchParams(location.search);
    [['category', '#buyerCategory'], ['market', '#buyerMarket']].forEach(([key, id]) => {
      const select = $(id);
      const wanted = query.get(key);
      if ([...select.options].some((o) => o.value === wanted)) select.value = wanted;
    });
    const product = query.get('product');
    if (product) $('#buyerDetails').value = `Product: ${product.slice(0, 80)}\nQuantity: `;
  }

  const map = $('#map');
  const regionEls = $$('[data-region]');
  const lanes = $$('.lane');
  const trail = $('#trail');
  const plane = $('#plane');
  const arrive = $('#arrive');
  const FLY = 2600;
  const REST = 900;
  let leg = 0;
  let clock = 0;
  let last = 0;
  let landed = false;
  let held = false;
  let frame = 0;

  // A plane flies each route from India in turn; hovering a region sends it there
  const startLeg = (index) => {
    leg = index;
    clock = 0;
    landed = false;
    arrive.classList.remove('go');
    trail.style.strokeDasharray = '0 2';
    trail.setAttribute('d', lanes[leg].querySelector('path').getAttribute('d'));
    regionEls.forEach((el) => el.style.removeProperty('--t'));
  };
  const fly = (now) => {
    clock += Math.min(now - last, 60);
    last = now;
    const raw = Math.min(1, clock / FLY);
    const t = raw * raw * (3 - 2 * raw);
    const length = trail.getTotalLength();
    const at = trail.getPointAtLength(length * t);
    const a = trail.getPointAtLength(Math.max(0, length * t - 2));
    const b = trail.getPointAtLength(Math.min(length, length * t + 2));
    const angle = Math.atan2(b.y - a.y, b.x - a.x) * 180 / Math.PI;
    plane.setAttribute('transform', `translate(${at.x} ${at.y}) rotate(${angle})`);
    trail.style.strokeDasharray = `${t} 2`;
    const button = $(`#regions [data-region="${lanes[leg].dataset.region}"]`);
    button.style.setProperty('--t', t);
    if (raw === 1 && !landed) {
      landed = true;
      arrive.setAttribute('cx', at.x);
      arrive.setAttribute('cy', at.y);
      arrive.classList.add('go');
    }
    if (clock > FLY + REST && !held) startLeg((leg + 1) % lanes.length);
    frame = requestAnimationFrame(fly);
  };
  if (map && !calm) {
    startLeg(0);
    new IntersectionObserver(([en]) => {
      cancelAnimationFrame(frame);
      map.classList.toggle('flying', en.isIntersecting);
      if (en.isIntersecting) {
        last = performance.now();
        frame = requestAnimationFrame(fly);
      }
    }, { threshold: 0.25 }).observe(map);
  }

  const focusRegion = (name) => {
    const index = lanes.findIndex((el) => el.dataset.region === name);
    held = index >= 0;
    if (held && !calm && index !== leg) startLeg(index);
    const lane = regionEls.some((el) => el.matches('.lane') && el.dataset.region === name);
    map.classList.toggle('focus', lane);
    regionEls.forEach((el) => el.classList.toggle('on', el.dataset.region === name));
  };
  if (map) regionEls.forEach((el) => {
    el.addEventListener('pointerenter', () => focusRegion(el.dataset.region));
    el.addEventListener('pointerleave', () => focusRegion(null));
    el.addEventListener('focus', () => focusRegion(el.dataset.region));
    el.addEventListener('blur', () => focusRegion(null));
    el.addEventListener('click', () => {
      $('#buyerMarket').value = el.dataset.region;
      goToForm();
    });
  });

  // Save the enquiry on the server. Without a server, hand over to the visitor's email app.
  form?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const d = Object.fromEntries(new FormData(form));
    const note = $('#formNote');
    const button = form.querySelector('[type=submit]');
    button.disabled = true;
    note.textContent = 'Sending your enquiry...';
    note.classList.remove('bad');
    let result = null;
    const endpoints = ['api/enquiry.php'];
    if (location.port !== '8010' && ['localhost', '127.0.0.1'].includes(location.hostname)) {
      endpoints.push('http://localhost:8010/api/enquiry.php');
    }
    for (const url of endpoints) {
      try {
        const response = await fetch(url, { method: 'POST', body: new FormData(form) });
        const json = await response.json();
        if (json && typeof json.ok === 'boolean') {
          result = json;
          break;
        }
      } catch { /* try next endpoint */ }
    }
    button.disabled = false;
    if (result?.ok) {
      note.textContent = 'Thank you. Your enquiry has been received and our team will contact you soon.';
      form.reset();
      form.dispatchEvent(new Event('input'));
      form.dispatchEvent(new Event('sent'));
    } else if (result?.message) {
      note.textContent = result.message;
      note.classList.add('bad');
    } else {
      const subject = encodeURIComponent(`Trade Enquiry: ${d.category} - ${d.name}`);
      const body = encodeURIComponent(
        `Name / Company: ${d.name}\nEmail: ${d.email}\nPhone: ${d.phone}\nCategory: ${d.category}\nDestination Market: ${d.market}\n\nRequirements:\n${d.details}`
      );
      note.textContent = 'We could not reach our server, so your email app should open with the enquiry. Press send there, or write to tradoshipglobal@gmail.com.';
      location.href = `mailto:tradoshipglobal@gmail.com?subject=${subject}&body=${body}`;
    }
  });
})();
