/* Painel: quadro ao vivo, cronômetros e confirmações. */
(() => {
  const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
  $('#p')?.addEventListener('click', () => print());
  $$('[data-auto]').forEach(s => s.onchange = () => s.form.submit());
  $$('[data-copy]').forEach(b => b.onclick = async () => { await navigator.clipboard?.writeText(b.dataset.copy); b.setAttribute('aria-label', 'Copiado'); b.style.color = '#07884a'; });
  $$('details.state,details.me').forEach(d => document.addEventListener('click', e => { if (!d.contains(e.target)) d.open = false; }));

  /* confirmação simples: o primeiro toque pergunta, o segundo faz */
  $$('[data-sure]').forEach(b => b.onclick = e => { if (b.dataset.armed) return; e.preventDefault(); b.dataset.armed = 1; const old = b.textContent; b.title = b.dataset.sure; b.textContent = 'Confirmar?'; setTimeout(() => { delete b.dataset.armed; b.textContent = old; }, 4000); });

  /* quanto a loja recebe por um preço e quanto cobrar para a comissão não sair do bolso dela (a mesma conta de Commission::priceFor) */
  const real = c => 'R$ ' + (c / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2 });
  const cents = v => { v = v.replace(/R\$|\s/g, ''); if (v.includes(',')) v = v.replace(/\./g, '').replace(',', '.'); return /^\d{1,7}(\.\d{1,2})?$/.test(v) ? Math.round(v * 100) : 0; };
  const gain = field => {
    const rate = +field.dataset.gain, note = document.createElement('small'); note.className = 'gain'; note.setAttribute('aria-live', 'polite'); field.after(note);
    const show = typed => {
      const price = cents(field.value); note.textContent = ''; if (!price) return;
      note.append('Você recebe ' + real(price - Math.round(price * rate / 10000)) + '.');
      if (!typed || !('suggest' in field.dataset) || rate >= 10000) return;
      const fair = Math.ceil(price * 10000 / (10000 - rate)), use = document.createElement('button');
      use.type = 'button'; use.className = 'btn btn-sm btn-soft'; use.textContent = 'Usar ' + real(fair);
      use.onclick = e => { e.preventDefault(); field.value = (fair / 100).toFixed(2).replace('.', ','); show(false); field.focus(); };
      note.append(` Para receber ${real(price)}, venda por ${real(fair)}.`, use);
    };
    field.addEventListener('input', () => show(true)); show(false);
  };
  $$('[data-gain]').forEach(gain);

  /* escolhas do produto: grupos prontos para tamanho, limite, meio a meio e adicionais */
  const box = $('[data-groups]');
  if (box) {
    let next = Date.now();
    const list = $('[data-list]', box), presets = { size: ['Tamanho', 1, 1, 'sum'], limit: ['Acompanhamentos', 0, 3, 'sum'], split: ['Sabores', 1, 2, 'average'], free: ['Adicionais', 0, '', 'sum'] };
    const copy = (model, group) => { const t = document.createElement('template'); t.innerHTML = $(model, box).innerHTML.replaceAll('__G__', group).replaceAll('__O__', next++); return t.content.firstElementChild; };
    const setup = g => {
      const [name, min, max, pricing] = ['title', 'min', 'max', 'pricing'].map(k => $(`[data-${k}]`, g)), rows = $('[data-options]', g);
      const check = () => {
        const a = +min.value || 0, b = +max.value || 0, split = pricing.value !== 'sum', filled = $$('[data-option]', rows).filter(r => $('[data-name]', r).value.trim());
        const on = filled.filter(r => $('[type=checkbox]', r).checked).length;
        const bad = (field, text) => field.setCustomValidity(text);
        [min, max].forEach(f => bad(f, /^\d*$/.test(f.value.trim()) ? '' : 'Use só números.'));
        if (min.validity.valid && a > on && filled.length) bad(min, 'Há menos opções à venda do que o mínimo. Ative uma opção ou pause o produto.');
        if (max.validity.valid && b && b < a) bad(max, 'O máximo não pode ser menor que o mínimo.');
        if (max.validity.valid && split && !b) bad(max, 'Informe em até quantas partes dá para dividir.');
        bad(name, filled.length && !name.value.trim() ? 'Dê um nome para o grupo.' : '');
        $$('[data-option]', rows).forEach(r => bad($('[data-name]', r), $('[data-price]', r).value.trim() && !$('[data-name]', r).value.trim() ? 'Dê um nome para esta opção.' : ''));
        $('[data-rule]', g).textContent = (a ? `O cliente precisa escolher ${b === a ? a : b ? `de ${a} a ${b}` : `pelo menos ${a}`}.` : b ? `O cliente pode escolher até ${b}, ou nenhuma.` : 'O cliente escolhe quantas quiser, ou nenhuma.')
          + (split ? ' O preço de cada sabor é o da pizza inteira. O cliente vê a regra de cobrança antes de pedir.' : '') + (pricing.value === 'highest' ? ' Atenção: alguns Procons consideram abusivo cobrar pelo sabor mais caro.' : '');
      };
      const drop = r => { $('[data-drop]', r).onclick = () => { r.remove(); check(); }; };
      const more = () => { const r = copy('[data-option-model]', g.dataset.group); rows.append(r); $$('[data-gain]', r).forEach(gain); drop(r); return r; };
      $$('[data-option]', rows).forEach(drop);
      $('[data-more]', g).onclick = () => { $('[data-name]', more()).focus(); check(); };
      $('[data-drop-group]', g).onclick = () => { g.remove(); };
      g.addEventListener('input', check); g.addEventListener('change', check); check();
      return { more, check, fill: v => [name, min, max, pricing].forEach((f, i) => { f.value = v[i]; }) };
    };
    $$('[data-group]', list).forEach(setup);
    $$('[data-new]', box).forEach(b => b.onclick = () => { const g = copy('[data-group-model]', 'n' + next++); list.append(g); const s = setup(g); s.fill(presets[b.dataset.new]); s.more(); s.more(); s.check(); $('[data-title]', g).focus(); });
  }

  /* balcão: produto com escolhas */
  const chooser = $('[data-chooser]');
  if (chooser) {
    const lines = [], out = $('[data-lines]'), field = $('[data-lines-field]'), count = $('[data-count]', chooser), put = $('[data-put]', chooser); let item, choice;
    const el = (tag, props = {}, ...kids) => { const e = Object.assign(document.createElement(tag), props); e.append(...kids); return e; };
    const total = () => { const missing = choice.missing(); put.disabled = !!missing; put.textContent = missing ? 'Falta escolher: ' + missing : 'Adicionar ' + real(choice.unit() * (+count.value || 1)); };
    const draw = () => {
      field.value = JSON.stringify(lines.map(l => ({ id: l.id, qty: l.qty, options: l.options.map(o => o.id) })));
      out.replaceChildren(...lines.map((l, n) => el('div', { className: 'pickline' }, el('span', {}, `${l.qty}x ${l.name}`, el('small', { textContent: [l.options.map(o => o.name).join(', '), real(l.unit * l.qty)].filter(Boolean).join(' · ') })), el('button', { type: 'button', className: 'btn btn-sm btn-line', textContent: 'Tirar', onclick: () => { lines.splice(n, 1); draw(); } }))));
    };
    $$('[data-choose]').forEach(b => b.onclick = () => { item = JSON.parse(b.dataset.choose); count.value = 1; $('h2', chooser).textContent = item.name; choice = HungerChoices($('[data-choices]', chooser), item, total); total(); chooser.returnValue = ''; chooser.showModal(); });
    count.oninput = total;
    chooser.onclose = () => { if (chooser.returnValue !== 'add') return; lines.push({ id: item.id, name: item.name, unit: choice.unit(), qty: +count.value || 1, options: choice.picked() }); draw(); };
  }

  /* entrega: o cliente paga a soma do que é do entregador com o que a loja quer ganhar */
  $$('[data-delivery]').forEach(form => {
    const pay = $('[name=courier_pay]', form), gain = $('[name=store_gain]', form), sum = $('[data-sum]', form);
    const show = () => {
      const p = cents(pay.value), g = cents(gain.value); sum.textContent = ''; if (!p) return;
      const total = document.createElement('b'); total.textContent = `O cliente paga ${real(p + g)}.`;
      sum.append(total, g ? ` ${real(p)} para o entregador e ${real(g)} para a loja.` : ' Tudo vai para o entregador.');
    };
    pay.oninput = gain.oninput = show; show();
  });

  /* ponto da loja no mapa */
  $$('[data-point]').forEach(box => {
    const field = $('[name=point]', box), note = $('[data-point-note]', box), see = $('[data-see]', box);
    const show = () => { const v = field.value.trim(); see.hidden = !v; see.href = /^https:\/\//.test(v) ? v : 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(v.replace(/\s/g, '')); };
    field.oninput = show; show();
    $('[data-here]', box).onclick = () => {
      if (!navigator.geolocation) { note.textContent = 'Este aparelho não informa a localização. Cole o link do Google Maps.'; return; }
      note.textContent = 'Procurando onde você está...';
      navigator.geolocation.getCurrentPosition(p => {
        field.value = p.coords.latitude.toFixed(6) + ', ' + p.coords.longitude.toFixed(6); show();
        const m = Math.round(p.coords.accuracy); note.textContent = m > 60 ? `Localização aproximada, com erro de até ${m} metros. Confira no mapa antes de salvar.` : 'Pronto. Confira no mapa e salve.';
      }, () => { note.textContent = 'Não conseguimos a sua localização. Libere no navegador ou cole o link do Google Maps.'; }, { enableHighAccuracy: true, timeout: 15000 });
    };
  });

  const ask = $('[data-ask]');
  $$('[data-refuse]').forEach(b => b.onclick = e => { e.preventDefault(); $('form', ask).action = b.form.action; $('h2', ask).textContent = 'Recusar o pedido #' + b.dataset.refuse + '?'; ask.showModal(); });
  if (ask) $('[data-no]', ask).onclick = () => ask.close();

  const tick = () => $$('[data-since]').forEach(t => { const m = Math.max(0, Math.floor(Date.now() / 60000 - t.dataset.since / 60)); $('span', t).textContent = String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0'); });
  tick(); setInterval(tick, 15000);

  const board = $('[data-board]');
  if (board) {
    const before = +(sessionStorage.getItem('hunger.new') || 0), now = +($('[data-new]')?.textContent || 0);
    sessionStorage.setItem('hunger.new', now);
    if (now > before) try { const a = new AudioContext(), o = a.createOscillator(), g = a.createGain(); o.connect(g).connect(a.destination); o.frequency.value = 880; g.gain.setValueAtTime(.15, a.currentTime); g.gain.exponentialRampToValueAtTime(.001, a.currentTime + .6); o.start(); o.stop(a.currentTime + .6); } catch { }
    setInterval(async () => {
      if (ask?.open || document.activeElement?.matches('input:not([type=radio]),select')) return;
      const r = await fetch('/pedidos/situacao').catch(() => null); if (!r) return;
      if (r.status === 401) { location.href = '/entrar'; return; }
      if (r.ok && (await r.json()).stamp !== board.dataset.board) location.reload();
    }, 5000);
  }
})();
