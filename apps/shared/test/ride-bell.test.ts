import assert from 'node:assert/strict';
import { test } from 'node:test';

import { nextRinging } from '../../entregador/src/ride-bell-rules.ts';

const desk = (online: boolean, ...ids: string[]) => ({ online, available: ids.map((id) => ({ id })) });

test('o sino toca para corrida que chega, não para as que já estavam ao abrir', () => {
  assert.deepEqual(nextRinging([], null, desk(true, 'a')), []);
  assert.deepEqual(nextRinging([], new Set(['a']), desk(true, 'a', 'b')), ['b']);
});

test('o sino continua até a corrida sair da lista ou o entregador ficar indisponível', () => {
  const ringing = ['b'];
  assert.equal(nextRinging(ringing, new Set(['a', 'b']), desk(true, 'a', 'b')), ringing);
  assert.deepEqual(nextRinging(ringing, new Set(['a', 'b']), desk(true, 'a')), []);
  assert.deepEqual(nextRinging(ringing, new Set(['b']), desk(false, 'b')), []);
});

test('depois de silenciada, a mesma corrida não volta a tocar', () => {
  assert.deepEqual(nextRinging([], new Set(['b']), desk(true, 'b')), []);
});
