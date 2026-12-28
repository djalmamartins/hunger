import assert from 'node:assert/strict';
import { test } from 'node:test';

import { isFull, missing, pickedOptions, toggle, unitPrice } from '../../cliente/src/choice-rules.ts';
import type { Group } from '../../cliente/src/types.ts';

const group = (id: number, min: number, max: number | null, pricing: Group['pricing'], prices: number[]): Group => ({
  id, name: `Grupo ${id}`, min, max, pricing, rule: '', note: null, options: prices.map((price, i) => ({ id: id * 10 + i, name: `Opção ${i}`, price })),
});
const size = group(1, 1, 1, 'sum', [1000, 1500]);
const extras = group(2, 0, 3, 'sum', [0, 200, 300, 400]);
const product = (groups: Group[]) => ({ price: 0, promo_price: null, groups });

test('tamanho obrigatório: falta até escolher, troca e não desmarca', () => {
  assert.equal(missing([size, extras], [])?.id, 1);
  assert.deepEqual(toggle(size, toggle(size, [21], 10), 11), [21, 11]);
  assert.deepEqual(toggle(size, [11], 11), [11]);
  assert.equal(missing([size, extras], [11]), null);
});

test('escolha até 3: a quarta não entra, e tirar uma libera', () => {
  const picked = [20, 21, 22];
  assert.equal(isFull(extras, picked), true);
  assert.deepEqual(toggle(extras, picked, 23), picked);
  assert.deepEqual(toggle(extras, toggle(extras, picked, 20), 23), [21, 22, 23]);
  assert.equal(unitPrice(product([size, extras]), [10, 21, 22]), 1500);
});

test('meio a meio: média arredondada ou o mais caro, com a parte no nome', () => {
  const average = group(3, 1, 2, 'average', [4990, 5291]);
  assert.equal(unitPrice(product([average]), [30, 31]), 5141);
  assert.equal(unitPrice(product([{ ...average, pricing: 'highest' }]), [30, 31]), 5291);
  assert.equal(unitPrice(product([average]), [30]), 4990);
  assert.deepEqual(pickedOptions([average], [31, 30]).map((o) => o.name), ['1/2 Opção 0', '1/2 Opção 1']);
  assert.deepEqual(pickedOptions([average], [31]).map((o) => o.name), ['Opção 1']);
});
