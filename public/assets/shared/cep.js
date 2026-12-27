/* Endereço começando pelo CEP: preenche rua, bairro, cidade e estado. A regra de cidade atendida é conferida de novo no servidor. */
(() => {
  document.querySelectorAll('input[data-cep]').forEach(zip => {
    const f = zip.form.elements, served = zip.dataset.cep === 'served', digits = () => zip.value.replace(/\D/g, '').slice(0, 8);
    const note = Object.assign(document.createElement('small'), { className: 'cep-note' }); note.setAttribute('role', 'status'); zip.after(note);
    let last = digits();
    const lock = on => ['city', 'state'].forEach(k => { f[k].readOnly = on; });
    const say = (text, bad = false) => { note.textContent = text; note.classList.toggle('bad', bad); };
    const mask = () => { const d = digits(); zip.value = d.length > 5 ? d.slice(0, 5) + '-' + d.slice(5) : d; };
    const look = async () => {
      mask(); const code = digits();
      if (code === last) return;
      last = code; zip.setCustomValidity(''); say('');
      if (code.length < 8) return;
      say('Buscando o endereço...');
      const r = await fetch('/cep/' + code).catch(() => null), a = r ? await r.json().catch(() => ({})) : {};
      if (code !== last) return;
      if (!r?.ok) {
        lock(false); if (r?.status === 404) zip.setCustomValidity(a.error);
        say(a.error || 'A busca de CEP não respondeu. Preencha o endereço à mão.', true); return;
      }
      ['street', 'district', 'city', 'state'].forEach(k => { f[k].value = a[k]; });
      lock(true);
      if (served && !a.served) { const text = `O Hunger ainda não chegou em ${a.city}/${a.state}.`; zip.setCustomValidity(text); say(text, true); }
      else { say(a.street ? '' : 'Este CEP vale para a cidade toda. Complete a rua e o bairro.'); (a.street ? f.address_number || f.number : f.street).focus(); }
      zip.dispatchEvent(new Event('change', { bubbles: true }));
    };
    zip.addEventListener('input', look);
    mask();
    // Endereço salvo escolhido na tela: vale o que já foi conferido.
    zip.addEventListener('filled', () => { mask(); last = digits(); zip.setCustomValidity(''); say(''); lock(true); });
  });
})();
