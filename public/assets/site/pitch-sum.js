/* Conta da página de lojas. Mesma regra de Commission::of: centavos inteiros e comissão só sobre os produtos. */
(() => {
  const box = document.querySelector('[data-sum]');
  if (!box) return;
  const plans = JSON.parse(box.dataset.sum), form = box.querySelector('form'), f = form.elements;
  const out = Object.fromEntries([...box.querySelectorAll('[data-out]')].map(e => [e.dataset.out, e]));
  const money = c => (c / 100 || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  const cents = v => { v = v.replace(/[^\d.,]/g, ''); if (v.includes(',')) v = v.replace(/\./g, '').replace(',', '.'); return Math.round((parseFloat(v) || 0) * 100); };
  const commission = (c, rate) => Math.round(c * rate / 10000);
  const draw = () => {
    const products = cents(f.products.value), courier = cents(f.courier.value), gain = courier ? cents(f.gain.value) : 0, orders = parseInt(f.orders.value.replace(/\D/g, ''), 10) || 0;
    const chosen = Number(form.querySelector('[name=plan]:checked')?.value || 0), plan = plans[chosen], cut = commission(products, plan.rate);
    const show = { products: money(products), fee: money(courier + gain), paid: money(products + courier + gain), courier: money(-courier), rate: ` ${(plan.rate / 100).toLocaleString('pt-BR')}%`, commission: money(-cut), net: money(products + gain - cut) };
    for (const [key, text] of Object.entries(show)) out[key].textContent = text;
    const months = plans.map(p => (products + gain - commission(products, p.rate)) * orders - p.monthly), best = months.indexOf(Math.max(...months));
    out.month.textContent = `${orders.toLocaleString('pt-BR')} ${orders === 1 ? 'pedido' : 'pedidos'} no mês`;
    box.querySelectorAll('[data-month]').forEach((row, i) => { row.classList.toggle('is-chosen', i === chosen); row.lastElementChild.textContent = money(months[i]); });
    out.hint.textContent = !courier && cents(f.gain.value) ? 'Para ganhar com a entrega, informe quanto você paga ao entregador.' : !orders || best === chosen || months[best] === months[chosen] ? '' : `Com esses números, o ${plans[best].name} deixa ${money(months[best] - months[chosen])} a mais no mês.`;
  };
  form.addEventListener('input', draw);
  form.addEventListener('submit', e => e.preventDefault());
  draw();
})();
