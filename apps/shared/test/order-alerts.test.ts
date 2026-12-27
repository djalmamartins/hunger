import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, readdirSync, readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

import { alertFor, compare, nearAlert } from '../../cliente/src/order-alerts-rules.ts';
import type { Status } from '../../cliente/src/types.ts';
import { distanceText, regionFor } from '../src/geo.ts';

const order = (status: Status, type: 'delivery' | 'pickup' = 'delivery', id = 'a') => ({ id, number: 1, status, type, store: { slug: 's', name: 'Burger', logo: null, phone: null }, cancel_reason: null });

test('cada etapa avisa uma vez só', () => {
  const first = compare({ a: 'new' }, [order('confirmed')]);
  assert.deepEqual(first.alerts.map((a) => a.kind), ['thumb']);
  assert.deepEqual(compare(first.known, [order('confirmed')]).alerts, []);
});

test('pedido visto pela primeira vez só é anotado', () => {
  const { known, alerts } = compare({}, [order('completed')]);
  assert.deepEqual(alerts, []);
  assert.deepEqual(known, { a: 'completed' });
});

test('resposta atrasada não volta a etapa', () => {
  const { known, alerts } = compare({ a: 'preparing' }, [order('confirmed')]);
  assert.deepEqual(alerts, []);
  assert.deepEqual(known, { a: 'preparing' });
});

test('várias etapas de uma vez avisam só a última, e cada pedido tem o seu aviso', () => {
  const { alerts } = compare({ a: 'new', b: 'ready' }, [order('ready'), order('completed', 'pickup', 'b')]);
  assert.deepEqual(alerts.map((a) => [a.order, a.status, a.kind]), [['a', 'ready', 'step'], ['b', 'completed', 'review']]);
});

test('cancelamento não ganha joinha, e retirada fala em retirar', () => {
  assert.equal(alertFor(order('cancelled')).kind, 'cancelled');
  assert.equal(alertFor(order('ready', 'pickup')).title, 'Pronto para retirar!');
});

test('os sons são os que o gerador produz', () => {
  const saved = fileURLToPath(new URL('../../cliente/assets/sounds', import.meta.url));
  const out = mkdtempSync(join(tmpdir(), 'sounds-'));
  execFileSync(process.execPath, [fileURLToPath(new URL('../../scripts/sounds.mjs', import.meta.url)), out]);
  assert.deepEqual(readdirSync(saved), readdirSync(out));
  for (const file of readdirSync(saved)) assert.ok(readFileSync(join(saved, file)).equals(readFileSync(join(out, file))), file);
});

test('avisa que o entregador está perto só a partir da distância combinada e com GPS confiável', () => {
  const home = { lat: -20.66, lng: -43.786 };
  const at = (meters: number, accuracy: number | null = 10) => ({ courier: { lat: home.lat + meters / 111_195, lng: home.lng, accuracy, at: '' }, destination: home, near_meters: 500 });
  const going = { id: 'a', status: 'delivering' as const };
  assert.equal(nearAlert(going, at(800), home), null);
  assert.equal(nearAlert(going, at(450), home)?.text, 'A cerca de 450 m de você.');
  assert.equal(nearAlert(going, at(450, 900), home), null);
  assert.equal(nearAlert({ id: 'a', status: 'completed' }, at(10), home), null);
  assert.equal(nearAlert(going, { ...at(10), courier: null }, home), null);
});

test('distância em texto', () => {
  assert.deepEqual([12, 430, 974, 980, 1240].map(distanceText), ['50 m', '450 m', '950 m', '1,0 km', '1,2 km']);
});

test('o mapa mostra todos os pontos e não aproxima demais quando estão juntos', () => {
  const far = regionFor([{ lat: -20.6, lng: -43.8 }, { lat: -20.7, lng: -43.7 }]);
  assert.ok(far.latitudeDelta > 0.1 && far.longitudeDelta > 0.1);
  assert.equal(regionFor([{ lat: -20.66, lng: -43.786 }, { lat: -20.6601, lng: -43.786 }]).latitudeDelta, 0.006);
});
