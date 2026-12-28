import assert from 'node:assert/strict';
import { test } from 'node:test';

import { holdStop, planStops, type StopRide } from '../../entregador/src/stops.ts';

const at = (lat: number) => ({ lat, lng: -43.78 });
const ride = (id: string, status: StopRide['status'], store = id): StopRide => ({ id, status, store: { name: store, address: 'Rua A' } });
const plan = (rides: StopRide[], me: ReturnType<typeof at> | null, points: Record<string, ReturnType<typeof at> | null>) =>
  planStops(rides, me, (id, kind) => points[`${kind} ${id}`] ?? null).map((s) => `${s.kind} ${s.rides.join('+')}`);

test('vai do mais perto para o mais longe, sem entregar antes de retirar', () => {
  // A casa do pedido "a" fica ao lado, mas a comida ainda está na loja.
  assert.deepEqual(plan([ride('a', 'ready'), ride('b', 'delivering')], at(0), { 'pickup a': at(2), 'dropoff a': at(0.1), 'dropoff b': at(1) }), ['dropoff b', 'pickup a', 'dropoff a']);
});

test('dois pedidos da mesma loja são uma retirada só, e a distância conta a partir da última parada', () => {
  const points = { 'pickup a': at(1), 'pickup b': at(1), 'dropoff a': at(5), 'dropoff b': at(3) };
  assert.deepEqual(plan([ride('a', 'ready', 'loja'), ride('b', 'ready', 'loja')], at(0), points), ['pickup a+b', 'dropoff b', 'dropoff a']);
});

test('parada sem ponto fica para o fim e nada se perde sem GPS', () => {
  assert.deepEqual(plan([ride('a', 'delivering'), ride('b', 'delivering')], at(0), { 'dropoff b': at(9) }), ['dropoff b', 'dropoff a']);
  assert.equal(plan([ride('a', 'ready'), ride('b', 'delivering')], null, {}).length, 3);
});

test('pedido que volta para a loja é parada, e o que espera decisão não', () => {
  const closed = (id: string, goods: string): StopRide => ({ ...ride(id, 'cancelled'), result: { goods } });
  assert.deepEqual(plan([ride('a', 'delivering'), closed('b', 'return'), closed('c', 'pending')], at(0), { 'dropoff a': at(2), 'return b': at(1) }), ['return b', 'dropoff a']);
});

test('entrega não concluída no caminho segue para a devolução dela, mesmo com outra parada mais perto', () => {
  const back = { kind: 'return' as const, rides: ['a'], point: at(5) };
  const near = { kind: 'dropoff' as const, rides: ['b'], point: at(1) };
  const held = { kind: 'dropoff' as const, rides: ['a'], point: at(0) };
  assert.equal(holdStop([near, back], held, 'a'), back);
  assert.equal(holdStop([near, { ...back, kind: 'dropoff', rides: ['c'] }], held, 'c'), near);
});
