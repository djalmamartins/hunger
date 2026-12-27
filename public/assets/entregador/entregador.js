/* Recarrega só quando a lista de corridas muda; vibra quando chega algo novo. */
(() => {
  if (!document.querySelector('[data-live]')) return; let last = null;
  setInterval(async () => { const r = await fetch('/situacao').catch(() => null); if (!r?.ok) return; const { stamp } = await r.json(); if (last !== null && stamp !== last) { navigator.vibrate?.(300); location.href = '/'+location.search; } last = stamp; }, 5000);
})();
