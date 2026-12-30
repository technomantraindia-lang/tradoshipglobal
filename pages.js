(() => {
  const $ = (s) => document.querySelector(s);
  const $$ = (s) => [...document.querySelectorAll(s)];
  const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const whenSeen = (el, fn) => new IntersectionObserver(([en]) => fn(en.isIntersecting), { threshold: 0.2 }).observe(el);

  // Why us: the seal of seven reasons
  const seal = $('#seal');
  if (seal) {
    const buttons = $$('#seal button');
    const core = seal.querySelector('.core');
    let current = 0;
    let held = false;
    let seen = false;
    const show = (i) => {
      current = i;
      buttons.forEach((b, n) => b.classList.toggle('on', n === i));
      $('#sealNum').textContent = i + 1;
      $('#sealTitle').textContent = buttons[i].dataset.title;
      $('#sealText').textContent = buttons[i].dataset.text;
      core.classList.remove('swap');
      void core.offsetWidth;
      core.classList.add('swap');
    };
    buttons.forEach((b, i) => ['click', 'pointerenter', 'focus'].forEach((type) => b.addEventListener(type, () => show(i))));
    seal.addEventListener('pointerenter', () => { held = true; });
    seal.addEventListener('pointerleave', () => { held = false; });
    seal.addEventListener('focusin', () => { held = true; });
    whenSeen(seal, (v) => { seen = v; });
    if (!calm) setInterval(() => { if (seen && !held) show((current + 1) % buttons.length); }, 3600);
  }

  // Products: mark the category being read
  const rail = $$('.rail a');
  if (rail.length) {
    const spy = new IntersectionObserver((list) => list.forEach((en) => {
      rail.find((a) => a.hash === `#${en.target.id}`)?.classList.toggle('current', en.isIntersecting);
    }), { rootMargin: '-40% 0px -55% 0px' });
    $$('main > section[id]').forEach((s) => spy.observe(s));
  }

  // Why us: each promise lights its ring
  $$('.vows li').forEach((li) => ['pointerenter', 'focus'].forEach((type) => li.addEventListener(type, () => {
    $$('.vows li').forEach((o) => o.classList.toggle('on', o === li));
    $('.rings').dataset.on = li.dataset.ring;
  })));

  // Global markets: split-flap board
  const board = $('#board');
  if (board && !calm) {
    const letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    const flip = (el, delay) => {
      const text = el.dataset.text;
      clearInterval(el.timer);
      let tick = -delay;
      el.timer = setInterval(() => {
        tick += 1;
        el.textContent = [...text].map((c, i) => (c === ' ' || tick > i + 4 ? c : letters[(tick + i * 7 + 26) % 26])).join('');
        if (tick > text.length + 4) clearInterval(el.timer);
      }, 55);
    };
    const flaps = $$('.flap');
    const once = new IntersectionObserver(([en]) => {
      if (!en.isIntersecting) return;
      flaps.forEach((el, i) => flip(el, i * 3));
      once.disconnect();
    }, { threshold: 0.2 });
    once.observe(board);
    $$('.row').forEach((row) => row.addEventListener('pointerenter', () => flip(row.querySelector('.flap'), 0)));
  }

  // Global markets: rotating globe
  const canvas = $('#globe');
  if (canvas && window.LAND) {
    const ctx = canvas.getContext('2d');
    const rad = Math.PI / 180;
    const vec = (lon, lat) => [Math.cos(lat * rad) * Math.sin(lon * rad), Math.sin(lat * rad), Math.cos(lat * rad) * Math.cos(lon * rad)];
    const land = [];
    for (let i = 0; i < window.LAND.length; i += 2) land.push(vec(window.LAND[i], window.LAND[i + 1]));
    const india = vec(78, 22);
    const places = { 'Middle East': [50, 25], Asia: [115, 32], Africa: [20, 2], Europe: [10, 50], 'North America': [-98, 40] };
    const names = [...Object.keys(places), 'Global'];
    const view = { lon: 60, lat: 20 };
    let target = { lon: 60, lat: 20 };
    let active = 'Middle East';
    let size = 0;
    let drag = null;
    let frame = 0;
    let since = 0;
    let time = 0;

    const select = (name) => {
      active = name;
      since = 0;
      const p = places[name];
      if (p) {
        const span = ((p[0] - 78 + 540) % 360) - 180;
        target = { lon: 78 + span * 0.55, lat: (p[1] + 22) / 2 };
      }
      $$('[data-globe]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.globe === name));
      const market = name === 'Global' ? 'Other Global Region' : name;
      $('#globeGo').href = `contact.html?market=${encodeURIComponent(market)}`;
      $('#globeGo').textContent = name === 'Global' ? 'Enquire from your market' : `Enquire for ${name}`;
      if (calm) { Object.assign(view, target); draw(); }
    };

    const project = ([x, y, z], lift = 1) => {
      const a = view.lon * rad;
      const b = view.lat * rad;
      const x1 = x * Math.cos(a) - z * Math.sin(a);
      const z1 = x * Math.sin(a) + z * Math.cos(a);
      const y2 = y * Math.cos(b) - z1 * Math.sin(b);
      const z2 = y * Math.sin(b) + z1 * Math.cos(b);
      const r = size * 0.42 * lift;
      return [size / 2 + x1 * r, size / 2 - y2 * r, z2, z2 > 0 || Math.hypot(x1, y2) * lift > 1];
    };

    // Point t of the way along the great circle from India, raised above the surface
    const arcPoint = (to, t) => {
      const angle = Math.acos(india.reduce((s, v, i) => s + v * to[i], 0));
      const v = india.map((n, i) => (n * Math.sin((1 - t) * angle) + to[i] * Math.sin(t * angle)) / Math.sin(angle));
      return project(v, 1 + Math.sin(Math.PI * t) * angle * 0.12);
    };

    const dot = (x, y, r, color) => {
      ctx.fillStyle = color;
      ctx.beginPath();
      ctx.arc(x, y, r, 0, Math.PI * 2);
      ctx.fill();
    };

    function draw() {
      ctx.clearRect(0, 0, size, size);
      const c = size / 2;
      const sea = ctx.createRadialGradient(c * 0.75, c * 0.7, size * 0.04, c, c, size * 0.42);
      sea.addColorStop(0, '#1b63c4');
      sea.addColorStop(1, '#06265c');
      dot(c, c, size * 0.42, sea);
      land.forEach((v) => {
        const [x, y, z] = project(v);
        if (z > 0) dot(x, y, size * 0.0034 * (0.5 + z * 0.6), `rgba(190,220,255,${0.3 + z * 0.65})`);
      });
      Object.entries(places).forEach(([name, p]) => {
        const to = vec(p[0], p[1]);
        const on = active === name || active === 'Global';
        ctx.strokeStyle = on ? '#f5b52e' : 'rgba(245,181,46,.3)';
        ctx.lineWidth = on ? 2.6 : 1.4;
        ctx.beginPath();
        let pen = false;
        for (let i = 0; i <= 48; i++) {
          const [x, y, , visible] = arcPoint(to, i / 48);
          if (!visible) pen = false;
          else if (pen) ctx.lineTo(x, y);
          else { ctx.moveTo(x, y); pen = true; }
        }
        ctx.stroke();
        if (on && !calm) {
          const [x, y, , visible] = arcPoint(to, (time / 2200) % 1);
          if (visible) dot(x, y, size * 0.011, '#fff');
        }
        const [x, y, z] = project(to);
        if (z > 0.1) {
          dot(x, y, on ? size * 0.011 : size * 0.007, on ? '#f5b52e' : '#fff');
          if (active === name) {
            ctx.font = `700 ${Math.max(13, size * 0.028)}px 'Plus Jakarta Sans', sans-serif`;
            ctx.textAlign = 'center';
            ctx.lineWidth = 4;
            ctx.strokeStyle = '#02153a';
            ctx.strokeText(name, x, y - size * 0.028);
            ctx.fillStyle = '#fff';
            ctx.fillText(name, x, y - size * 0.028);
          }
        }
      });
      const [x, y, z] = project(india);
      if (z > 0) {
        dot(x, y, size * 0.017, '#fff');
        dot(x, y, size * 0.01, '#e2603a');
      }
    }

    const resize = () => {
      size = canvas.clientWidth;
      const ratio = Math.min(devicePixelRatio || 1, 2);
      canvas.width = canvas.height = size * ratio;
      ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
      draw();
    };

    let last = 0;
    const loop = (now) => {
      const step = Math.min(now - last, 50);
      last = now;
      time += step;
      since += step;
      if (!drag) {
        const turn = ((target.lon - view.lon + 540) % 360) - 180;
        view.lon += turn * step * 0.003;
        view.lat += (target.lat - view.lat) * step * 0.003;
        if (since > 4500) select(names[(names.indexOf(active) + 1) % names.length]);
      }
      draw();
      frame = requestAnimationFrame(loop);
    };

    canvas.addEventListener('pointerdown', (e) => {
      drag = { x: e.clientX, y: e.clientY };
      canvas.setPointerCapture(e.pointerId);
    });
    canvas.addEventListener('pointermove', (e) => {
      if (!drag) return;
      view.lon -= (e.clientX - drag.x) * 0.35;
      view.lat = Math.max(-50, Math.min(60, view.lat + (e.clientY - drag.y) * 0.35));
      drag = { x: e.clientX, y: e.clientY };
      if (calm) draw();
    });
    ['pointerup', 'pointercancel'].forEach((t) => canvas.addEventListener(t, () => {
      drag = null;
      target = { ...view };
      since = 0;
    }));
    $$('[data-globe]').forEach((b) => b.addEventListener('click', () => select(b.dataset.globe)));
    new ResizeObserver(resize).observe(canvas);
    select(active);
    if (!calm) whenSeen(canvas, (v) => {
      cancelAnimationFrame(frame);
      if (v) { last = performance.now(); frame = requestAnimationFrame(loop); }
    });
  }

  // Contact: live preview, copy buttons and the take-off
  const form = $('#enquiryForm');
  if (form && $('.slip')) {
    const defaults = {};
    $$('[data-live]').forEach((el) => { defaults[el.dataset.live] = el.textContent; });
    const preview = () => {
      $$('[data-live]').forEach((el) => {
        el.textContent = form.elements[el.dataset.live].value.trim() || defaults[el.dataset.live];
      });
    };
    form.addEventListener('input', preview);
    form.addEventListener('change', preview);
    preview();
    form.addEventListener('sent', () => {
      const fly = $('#fly');
      fly.classList.remove('go');
      void fly.getBoundingClientRect();
      fly.classList.add('go');
    });
  }
  $$('.copy').forEach((b) => b.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(b.dataset.copy);
      b.textContent = 'Copied';
    } catch {
      b.textContent = 'Select and copy';
    }
    setTimeout(() => { b.textContent = 'Copy'; }, 2000);
  }));
})();
