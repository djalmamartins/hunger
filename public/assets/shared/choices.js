/* Escolhas de um produto (tamanho, sabores, adicionais): site e balcão. A mesma regra de Catalog\Choices, que é quem vale. */
window.HungerChoices = (box, item, changed) => {
  const money = c => (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  const el = (tag, props = {}, ...kids) => { const e = Object.assign(document.createElement(tag), props); e.append(...kids); return e; };
  const price = (pricing, list) => { const sum = list.reduce((s, v) => s + v, 0); return pricing === 'highest' ? Math.max(...list) : pricing === 'average' ? Math.round(sum / list.length) : sum; };
  const label = (g, o) => o.price ? (item.price || !g.min ? '+ ' : '') + money(o.price) : g.min ? '' : 'grátis';
  const groups = item.groups.map(g => {
    const inputs = g.options.map(o => Object.assign(el('input', { type: g.min === 1 && g.max === 1 ? 'radio' : 'checkbox', name: 'g' + g.id }), { onchange: e => sync(e.target) }));
    const picked = () => g.options.filter((_, i) => inputs[i].checked);
    const sync = input => {
      if (input && g.max === 1) inputs.forEach(i => { if (i !== input) i.checked = false; });
      const full = g.max > 1 && picked().length >= g.max;
      inputs.forEach(i => { i.disabled = full && !i.checked; });
      if (input) changed();
    };
    return { g, inputs, picked, node: el('fieldset', {}, el('legend', {}, g.name, el('small', { textContent: [g.rule, g.note].filter(Boolean).join('. ') })), ...g.options.map((o, i) => el('label', {}, inputs[i], o.name, el('span', { textContent: label(g, o) })))) };
  });
  box.replaceChildren(...groups.map(x => x.node));
  return {
    /** nome do primeiro grupo obrigatório ainda sem escolha */
    missing: () => groups.find(x => x.picked().length < x.g.min)?.g.name,
    unit: () => item.price + groups.reduce((s, x) => { const p = x.picked(); return s + (p.length ? price(x.g.pricing, p.map(o => o.price)) : 0); }, 0),
    picked: () => groups.flatMap(x => { const p = x.picked(); return p.map(o => ({ id: o.id, name: (x.g.pricing !== 'sum' && p.length > 1 ? `1/${p.length} ` : '') + o.name })); }),
  };
};
