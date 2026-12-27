/* Recarrega só quando a lista de corridas muda; vibra quando chega algo novo. */
(() => {
  const live = document.querySelector('[data-live]'); if (!live) return;
  // Quem está digitando o código do cliente não perde o que escreveu.
  const typing = () => [...document.querySelectorAll('[name=code]')].some(i => i.value || i === document.activeElement);
  setInterval(async () => { if (typing()) return; const r = await fetch('/situacao').catch(() => null); if (!r?.ok) return; const { stamp } = await r.json(); if (stamp !== live.dataset.live) { navigator.vibrate?.(300); location.href = '/'+location.search; } }, 5000);
})();
