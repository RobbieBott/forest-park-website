(() => {
  const $ = (s, el = document) => el.querySelector(s), $$ = (s, el = document) => [...el.querySelectorAll(s)];
  const still = matchMedia('(prefers-reduced-motion: reduce)');

  // Menu
  const burger = $('.burger'), all = $('#all-pages');
  const menu = (open) => { all.hidden = !open; burger.setAttribute('aria-expanded', open); };
  burger?.addEventListener('click', () => menu(all.hidden));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && all && !all.hidden) { menu(false); burger.focus(); } });
  document.addEventListener('click', (e) => { if (all && !all.hidden && !e.target.closest('.top')) menu(false); });

  // The service times tuck away on the way down, and the big photo grows to the edges
  const grow = $$('.grow');
  const onScroll = () => {
    document.body.classList.toggle('scrolled', scrollY > 60);
    for (const el of grow) {
      const p = still.matches ? 0 : 1 - Math.min(1, Math.max(0, (el.getBoundingClientRect().top - innerHeight * 0.12) / (innerHeight * 0.5)));
      el.style.setProperty('--in', 27 * (1 - p) + 'px');
      el.style.setProperty('--gr', 32 * (1 - p) + 'px');
    }
  };
  addEventListener('scroll', onScroll, { passive: true });
  addEventListener('resize', onScroll);
  onScroll();

  // Photo cards: the words and the button slide up when you point at one, or tap it on a phone
  const cards = [];
  for (const card of $$('.pluscard')) {
    const link = $('.wp-block-buttons a', card), title = $('h3', card);
    if (!link || !title) continue;
    const slide = document.createElement('div'), name = document.createElement('strong'), plus = document.createElement('a');
    slide.className = 'slide';
    name.textContent = title.textContent;
    name.setAttribute('aria-hidden', 'true'); // the card already says it
    slide.append(name, ...$$('p, .wp-block-buttons', card));
    plus.className = 'plus';
    plus.href = link.href;
    plus.tabIndex = -1;
    plus.setAttribute('aria-hidden', 'true');
    plus.innerHTML = '<svg width="20" height="20" viewBox="0 0 20 20"><path d="M10 1v18M1 10h18"/></svg><svg width="20" height="20" viewBox="0 0 20 20"><path d="M3 3l7 7-7 7M10 3l7 7-7 7"/></svg>';
    card.append(plus, slide);
    card.classList.add('slides');
    cards.push(card);

    let finger = false;
    card.addEventListener('pointerdown', (e) => { finger = e.pointerType !== 'mouse'; });
    card.addEventListener('click', (e) => {
      if (slide.contains(e.target)) return;
      if (!finger) { if (!plus.contains(e.target)) link.click(); return; }
      if (card.classList.contains('open') && plus.contains(e.target)) return;
      e.preventDefault();
      const open = !card.classList.contains('open');
      for (const c of cards) c.classList.toggle('open', c === card && open);
    });
  }

  // The moving row of art: a second copy makes it endless
  for (const belt of $$('.belt')) {
    const items = $$('.wp-block-image', belt), run = document.createElement('div');
    if (!items.length) continue;
    run.className = 'belt-run';
    items[0].before(run);
    run.append(...items);
    if (still.matches) continue;
    while (run.children.length * 286 < innerWidth) run.append(...items.map((i) => i.cloneNode(true)));
    for (const i of [...run.children]) { const c = i.cloneNode(true); c.setAttribute('aria-hidden', 'true'); $$('a', c).forEach((a) => (a.tabIndex = -1)); run.append(c); }
  }

  // Watch a message without leaving the page
  let player;
  const watch = (id) => {
    if (!player) {
      player = document.createElement('dialog');
      player.className = 'player';
      player.innerHTML = '<button type="button" aria-label="Close">&times;</button>';
      $('button', player).onclick = () => player.close();
      player.onclick = (e) => { if (e.target === player) player.close(); };
      player.onclose = () => $('iframe', player)?.remove();
      document.body.append(player);
    }
    const f = document.createElement('iframe');
    f.src = `${FP.bridge}/watch/${encodeURIComponent(id)}`;
    f.title = 'Message'; f.allow = 'autoplay; fullscreen; picture-in-picture'; f.allowFullscreen = true;
    player.append(f);
    player.showModal();
  };
  document.addEventListener('click', (e) => { const b = e.target.closest('[data-watch]'); if (b) watch(b.dataset.watch); });

  // Every message, with search
  for (const box of $$('.message-browser')) {
    const list = $('.messages', box), search = $('input', box), series = $('select', box), more = $('.show-more', box);
    const sample = $('li', list);
    let items = [], shown = 12;
    const draw = () => {
      const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
      const found = items.filter((m) => (!series.value || m.series === series.value) && words.every((w) => `${m.title} ${m.by} ${m.series} ${m.date}`.toLowerCase().includes(w)));
      list.replaceChildren(...found.slice(0, shown).map((m) => {
        const li = sample.cloneNode(true);
        $('button', li).dataset.watch = m.id;
        $('img', li).src = m.picture;
        $('strong', li).textContent = m.title;
        $('small', li).textContent = [m.date, m.by].filter(Boolean).join(' | ');
        return li;
      }));
      if (!found.length) list.innerHTML = '<li>No messages match that search.</li>';
      more.hidden = found.length <= shown;
    };
    if (!sample) continue;
    fetch(FP.messages).then((r) => r.json()).then((all) => {
      items = all;
      for (const s of new Set(all.map((m) => m.series).filter(Boolean))) series.append(new Option(s, s));
      search.oninput = series.onchange = () => { shown = 12; draw(); };
      more.onclick = () => { shown += 24; draw(); };
    }).catch(() => { $('.tools', box).hidden = true; more.hidden = true; });
  }

  // The calendar says how tall it is
  addEventListener('message', (e) => {
    if (e.origin !== new URL(FP.bridge).origin) return;
    for (const f of $$('iframe.cal')) {
      if (f.contentWindow !== e.source) continue;
      if (e.data?.sundayBridgeHeight) f.style.height = e.data.sundayBridgeHeight + 'px';
      if (e.data?.sundayBridgeTop) f.scrollIntoView({ block: 'start' });
    }
  });

  // Fields that only show for one choice in the list above them
  for (const form of $$('.fp-form')) {
    const show = () => { let list; for (const f of form.children) { if (f.dataset.if) f.hidden = list?.value !== f.dataset.if; else list = $('select', f) || list; }
      $$('h4', form).forEach((h) => { let f = h.nextElementSibling, any = false; while (f && f.tagName !== 'H4' && !$('button', f)) { any ||= !f.hidden; f = f.nextElementSibling; } h.hidden = !any; }); };
    form.addEventListener('change', show);
    show();
  }

  // Each form gets a signed pass from the server when its page opens, so posts that skip the page are turned away
  const passes = new WeakMap();
  const getPass = (form) => {
    if (!passes.has(form)) passes.set(form, fetch(FP.pass + '?form=' + encodeURIComponent(form.elements.form.value), { cache: 'no-store' }).then((r) => r.json()).then((a) => a.pass || '').catch(() => { passes.delete(form); return ''; }));
    return passes.get(form);
  };
  $$('.fp-form').forEach(getPass);

  // Forms answer in place
  document.addEventListener('submit', async (e) => {
    const form = e.target.closest('.fp-form');
    if (!form) return;
    e.preventDefault();
    if (form.elements.fp_pass) form.elements.fp_pass.value = await getPass(form);
    const button = $('button', form);
    let msg = $('.form-msg', form);
    if (!msg) { msg = document.createElement('p'); msg.setAttribute('role', 'status'); form.append(msg); }
    msg.className = 'form-msg'; msg.textContent = 'Sending…'; button.disabled = true;
    try {
      const r = await fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
      const a = await r.json();
      if (a.ok) { form.replaceChildren(msg); } else { msg.classList.add('bad'); if (window.turnstile) try { turnstile.reset(form); } catch {} }
      msg.textContent = a.message;
      msg.scrollIntoView({ block: a.ok ? 'center' : 'nearest' }); // the form just shrank to one line, so the page would be left below it
    } catch { msg.classList.add('bad'); msg.textContent = 'That did not go through. Please try again, or call the church office.'; }
    button.disabled = false;
  });
})();
