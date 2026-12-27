export type Line = { key: string; product: string; name: string; image: string | null; unit: number; options: { id: number; name: string }[]; quantity: number };
export type Cart = { store: { slug: string; name: string }; lines: Line[] };

const MAX = 99;

/** O valor daqui é só para mostrar; quem cobra é o servidor. Mesmo produto com os mesmos adicionais soma na mesma linha. */
export function addLine(cart: Cart | null, store: Cart['store'], line: Omit<Line, 'key'>): Cart {
  const key = [line.product, ...line.options.map((o) => o.id).sort((a, b) => a - b)].join(':');
  const lines = cart?.store.slug === store.slug ? cart.lines : [];
  const same = lines.find((l) => l.key === key);
  return {
    store,
    lines: same ? lines.map((l) => (l === same ? { ...l, ...line, key, quantity: Math.min(MAX, l.quantity + line.quantity) } : l)) : [...lines, { ...line, key }],
  };
}

/** Zero tira a linha; sem linhas, o carrinho deixa de existir. */
export function changeQuantity(cart: Cart | null, key: string, quantity: number): Cart | null {
  if (!cart) return null;
  const lines = cart.lines.map((l) => (l.key === key ? { ...l, quantity: Math.min(MAX, quantity) } : l)).filter((l) => l.quantity > 0);
  return lines.length ? { ...cart, lines } : null;
}

export const countItems = (cart: Cart | null) => cart?.lines.reduce((sum, l) => sum + l.quantity, 0) ?? 0;
export const subtotal = (cart: Cart | null) => cart?.lines.reduce((sum, l) => sum + l.unit * l.quantity, 0) ?? 0;
export const toItems = (cart: Cart) => cart.lines.map((l) => ({ id: l.product, qty: l.quantity, options: l.options.map((o) => o.id) }));
