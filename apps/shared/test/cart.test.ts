import assert from 'node:assert/strict';
import { test } from 'node:test';

import { addLine, changeQuantity, countItems, subtotal, toItems } from '../../cliente/src/cart-rules.ts';

const store = { slug: 'burger', name: 'Burger' };
const line = (options: number[], quantity = 1) => ({ product: 'p1', name: 'Lanche', image: null, unit: 1000, options: options.map((id) => ({ id, name: String(id) })), quantity });

test('mesmo produto e adicionais somam, em qualquer ordem', () => {
  const cart = addLine(addLine(addLine(null, store, line([2, 1])), store, line([1, 2], 2)), store, line([]));
  assert.equal(cart.lines.length, 2);
  assert.equal(countItems(cart), 4);
  assert.equal(subtotal(cart), 4000);
  assert.deepEqual(toItems(cart)[1], { id: 'p1', qty: 1, options: [] });
});

test('outra loja começa um carrinho novo; zerar tira a linha e o carrinho', () => {
  const cart = addLine(addLine(null, store, line([])), { slug: 'pizza', name: 'Pizza' }, line([]));
  assert.equal(cart.store.slug, 'pizza');
  assert.equal(countItems(cart), 1);
  assert.equal(changeQuantity(cart, cart.lines[0].key, 0), null);
});
