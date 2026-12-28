/* Painel: quadro ao vivo, cronômetros e confirmações. */
(() => {
  const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
  $('#p')?.addEventListener('click', () => print());
  $$('[data-auto]').forEach(s => s.onchange = () => s.form.submit());
  $$('[data-copy]').forEach(b => b.onclick = async () => { await navigator.clipboard?.writeText(b.dataset.copy); b.setAttribute('aria-label', 'Copiado'); if (b.textContent.trim()) b.textContent = 'Copiado'; b.style.color = '#07884a'; });
  $$('details.state,details.me').forEach(d => document.addEventListener('click', e => { if (!d.contains(e.target)) d.open = false; }));

  /* confirmação simples: o primeiro toque pergunta, o segundo faz */
  $$('[data-sure]').forEach(b => b.onclick = e => { if (b.dataset.armed) return; e.preventDefault(); b.dataset.armed = 1; const old = b.textContent; b.title = b.dataset.sure; b.textContent = 'Confirmar?'; setTimeout(() => { delete b.dataset.armed; b.textContent = old; }, 4000); });

  /* quanto a loja recebe por um preço e quanto cobrar para a comissão não sair do bolso dela (a mesma conta de Commission::priceFor) */
  const real = c => 'R$ ' + (c / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2 });
  const cents = v => { v = v.replace(/R\$|\s/g, ''); if (v.includes(',')) v = v.replace(/\./g, '').replace(',', '.'); return /^\d{1,7}(\.\d{1,2})?$/.test(v) ? Math.round(v * 100) : 0; };
  $$('[data-gain]').forEach(field => {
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
  });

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
