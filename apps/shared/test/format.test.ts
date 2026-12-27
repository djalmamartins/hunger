import assert from 'node:assert/strict';
import { test } from 'node:test';

import { cpfMask, dateMask, dayAndTime, districtKey, fromIsoDate, money, phoneMask, requestKey, toIsoDate } from '../src/format.ts';

test('dinheiro em centavos', () => {
  assert.equal(money(5290), 'R$ 52,90');
  assert.equal(money(123456789), 'R$ 1.234.567,89');
  assert.equal(money(-5), '-R$ 0,05');
});

test('máscaras', () => {
  assert.equal(phoneMask('31999990000'), '(31) 99999-0000');
  assert.equal(phoneMask('3133330000'), '(31) 3333-0000');
  assert.equal(phoneMask('(31) '), '(31');
  assert.equal(cpfMask('52998224725'), '529.982.247-25');
  assert.equal(dateMask('10051990'), '10/05/1990');
});

test('datas', () => {
  assert.equal(toIsoDate('10/05/1990'), '1990-05-10');
  assert.equal(toIsoDate('10/05/19'), '');
  assert.equal(fromIsoDate('1990-05-10'), '10/05/1990');
  const now = new Date(2026, 11, 27, 0, 30);
  assert.equal(dayAndTime(new Date(2026, 11, 26, 23, 50).toISOString(), now), 'Ontem, 23:50');
});

test('bairro igual ao do servidor e chave de envio válida', () => {
  assert.equal(districtKey(' São  Sebastião '), 'sao-sebastiao');
  assert.match(requestKey(), /^[0-9a-f-]{36}$/);
});
