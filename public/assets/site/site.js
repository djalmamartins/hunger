/* Carrinho, escolha de itens, favoritos, prévia do total e acompanhamento. Preço final é sempre o do servidor. */
(() => {
  const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const money = c => (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  const csrf = document.body.dataset.csrf, KEY = 'hunger.cart';
  const el = (tag, props = {}, ...kids) => { const e = Object.assign(document.createElement(tag), props); e.append(...kids); return e; };
  let cart = { store: null, items: [] };
  try { cart = JSON.parse(localStorage.getItem(KEY)) || cart; } catch { }
  const unit = i => i.unit ?? i.price + i.options.reduce((s, o) => s + (o.price || 0), 0); // sem unit: carrinho guardado antes dos grupos
  const subtotal = () => cart.items.reduce((s, i) => s + unit(i) * i.qty, 0);
  const uuid = () => { const b = crypto.getRandomValues(new Uint8Array(16)); b[6] = b[6] & 15 | 64; b[8] = b[8] & 63 | 128; const h = [...b].map(x => x.toString(16).padStart(2, '0')).join(''); return h.replace(/(.{8})(.{4})(.{4})(.{4})(.{12})/, '$1-$2-$3-$4-$5'); };
  const save = () => { cart.key = uuid(); try { localStorage.setItem(KEY, JSON.stringify(cart)); } catch { } draw(); document.dispatchEvent(new Event('cart')); };

  const line = (i, n) => {
    const qty = el('span', { className: 'qty' });
    const btn = (label, text, d) => el('button', { type: 'button', textContent: text, ariaLabel: label + ' ' + i.name, onclick: () => { i.qty += d; if (i.qty < 1) cart.items.splice(n, 1); if (!cart.items.length) cart.store = null; save(); } });
    qty.append(btn('Menos', '−', -1), el('b', { textContent: i.qty }), btn('Mais', '+', 1));
    const row = el('div', { className: 'line' });
    if (i.image) row.append(el('img', { src: i.image, alt: '' }));
    const text = el('span', {}, el('b', { textContent: i.name }));
    if (i.options.length) text.append(el('small', { textContent: i.options.map(o => o.name).join(', ') }));
    text.append(el('small', { textContent: money(unit(i) * i.qty) }));
    row.append(text, qty); return row;
  };
  const draw = () => {
    const n = cart.items.reduce((s, i) => s + i.qty, 0), box = $('[data-cart-items]');
    $$('[data-cart-count]').forEach(b => { b.textContent = n; b.hidden = !n; });
    $('[data-cart-store]').textContent = cart.store ? cart.store.name : '';
    box.replaceChildren(...(n ? cart.items.map(line) : [el('p', { className: 'empty', textContent: 'Seu carrinho está vazio.' })]));
    $('[data-cart-subtotal]').textContent = money(subtotal());
    $('[data-cart-go]').style.display = n ? '' : 'none';
  };
  const drawer = $('[data-cart]');
  $$('[data-cart-open]').forEach(b => b.onclick = () => drawer.showModal());
  $('[data-cart-close]').onclick = () => drawer.close();
  $('[data-cart-clear]').onclick = () => { cart = { store: null, items: [] }; save(); };
  drawer.onclick = e => { if (e.target === drawer) drawer.close(); };

  /* menu */
  const menu = $('[data-menu]');
  $('[data-menu-open]').onclick = () => menu.showModal();
  $('[data-menu-close]').onclick = () => menu.close();
  addEventListener('pageshow', e => { if (e.persisted) menu.close(); }); // voltar no navegador não reabre a página com o menu na frente

  /* escolher item */
  const shop = $('[data-shop]'), pick = $('[data-pick]');
  if (shop && pick) {
    const store = JSON.parse(shop.dataset.shop); let item, qty, choice;
    const total = () => { $('[data-qty]').textContent = qty; const b = $('[data-add]'); const missing = choice.missing(); b.disabled = !store.open || !!missing; b.textContent = !store.open ? 'Loja fechada agora' : missing ? 'Falta escolher: ' + missing : 'Adicionar ' + money(choice.unit() * qty); };
    $$('[data-item]').forEach(b => b.onclick = () => {
      item = JSON.parse(b.dataset.item); qty = 1;
      const img = $('[data-pick-img]'); img.hidden = !item.image; if (item.image) img.src = item.image;
      $('[data-pick-name]').textContent = item.name; $('[data-pick-desc]').textContent = item.description || '';
      choice = HungerChoices($('[data-pick-options]'), item, total);
      total(); pick.showModal(); pick.scrollTop = 0;
    });
    $('[data-less]').onclick = () => { qty = Math.max(1, qty - 1); total(); };
    $('[data-plus]').onclick = () => { qty = Math.min(99, qty + 1); total(); };
    pick.onclose = () => {
      if (pick.returnValue !== 'add') return; pick.returnValue = '';
      if (cart.store && cart.store.slug !== store.slug) cart = { store: null, items: [] };
      cart.store = { slug: store.slug, name: store.name };
      const options = choice.picked(), same = cart.items.find(i => i.id === item.id && i.options.map(o => o.id).join() === options.map(o => o.id).join());
      same ? same.qty += qty : cart.items.push({ id: item.id, name: item.name, unit: choice.unit(), image: item.image, options, qty });
      save(); drawer.showModal();
    };
  }

  /* favoritos */
  $$('[data-fav]').forEach(b => b.onclick = async () => {
    if (document.body.dataset.user !== '1') { location.href = '/entrar'; return; }
    const r = await fetch('/favoritos', { method: 'POST', body: new URLSearchParams({ csrf, store: b.dataset.fav }) });
    if (r.ok) { const { favorite } = await r.json(); b.classList.toggle('on', favorite); b.setAttribute('aria-pressed', favorite); }
  });

  /* finalizar */
  const form = $('[data-checkout]');
  if (form) {
    const f = form.elements;
    const payload = () => ({ store: cart.store?.slug, items: cart.items.map(i => ({ id: i.id, qty: i.qty, options: i.options.map(o => o.id) })) });
    let turn = 0, timer;
    const quote = async () => {
      if (!cart.items.length) return; const mine = ++turn;
      const err = $('[data-quote-error]'), send = $('[data-send]');
      const r = await fetch('/cotacao', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ...payload(), type: f.type.value, district: f.district.value, city: f.city.value, state: f.state.value, coupon: f.coupon.value }) });
      const q = await r.json(); if (mine !== turn) return;
      err.hidden = !q.error; err.textContent = q.error || ''; send.disabled = !!q.error;
      ['subtotal', 'fee', 'discount', 'total'].forEach(k => $(`[data-q=${k}]`).textContent = q.error ? (k === 'subtotal' ? money(subtotal()) : '—') : (k === 'discount' && q[k] ? '-' : '') + money(q[k]));
      $('[data-eta]').textContent = q.eta ? 'Previsão: ' + q.eta : '';
    };
    const later = () => { clearTimeout(timer); timer = setTimeout(quote, 350); };
    const mode = () => { const d = f.type.value === 'delivery'; $('[data-address]').hidden = !d; ['street', 'address_number', 'district'].forEach(n => f[n].required = d); f.zipcode.required = d && !f.city.value; $('[data-change]').hidden = f.payment_method.value !== 'cash'; };
    const show = () => {
      const empty = !cart.items.length; form.hidden = empty; $('[data-empty]').hidden = !empty;
      $('[data-sum-store]').textContent = cart.store?.name || ''; $('[data-sum-items]').replaceChildren(...cart.items.map(line)); quote();
    };
    const saved = $('[data-saved]'), fill = () => { if (saved?.value) Object.entries(JSON.parse(saved.value)).forEach(([k, v]) => { if (f[k]?.type === 'checkbox') f[k].checked = !!v; else if (f[k]) f[k].value = v || ''; }); if (saved) f.zipcode.dispatchEvent(new Event('filled')); };
    if (saved) saved.onchange = () => { if (!saved.value) ['street', 'address_number', 'complement', 'district', 'zipcode', 'city', 'state'].forEach(k => { f[k].value = ''; }); if (!saved.value) f.at_door.checked = false; fill(); mode(); quote(); };
    form.onchange = () => { mode(); later(); }; f.district.oninput = later; $('[data-coupon]').onclick = quote;
    form.onsubmit = () => { f.cart.value = JSON.stringify(payload()); f.request_key.value = cart.key; };
    document.addEventListener('cart', show); fill(); mode(); show();
  }

  /* acompanhar */
  const track = $('[data-track]');
  if (track) {
    if (track.dataset.fresh !== undefined) { cart = { store: null, items: [] }; save(); history.replaceState(null, '', location.pathname); }
    if (!['completed', 'cancelled'].includes(track.dataset.status)) setInterval(async () => {
      if (document.hidden) return;
      const r = await fetch(`/pedido/${track.dataset.track}/situacao`).catch(() => null); if (!r?.ok) return;
      const s = await r.json(); if (s.status !== track.dataset.status || (s.courier || '') !== track.dataset.courier || (s.arrival || '') !== track.dataset.arrival) location.reload();
    }, 6000);
  }

  /* localização: a busca por distância entra com o módulo de mapa; até lá o bairro é conferido ao finalizar */
  const loc = $('[data-locate]');
  if (loc) loc.onclick = () => { location.href = '/restaurantes?endereco='; };

  let prompt; const install = $('[data-install]');
  addEventListener('beforeinstallprompt', e => { e.preventDefault(); prompt = e; });
  if (install) install.onclick = () => prompt ? prompt.prompt() : (install.nextElementSibling.textContent = 'No menu do navegador, toque em "Adicionar à tela de início".');
  draw();
})();
