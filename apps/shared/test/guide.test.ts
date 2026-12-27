import assert from 'node:assert/strict';
import { test } from 'node:test';

import { progress, speech, stepText, track, type Directions } from '../../entregador/src/guide.ts';
import { holdStop, type Stop } from '../../entregador/src/stops.ts';

// Um grau de latitude são uns 111 km: 0.001 é cerca de 111 m. Sobe 556 m, vira à direita e anda uns 520 m.
const route: Directions = {
  meters: 1076, seconds: 215,
  line: [[-20.665, -43.786], [-20.66, -43.786], [-20.66, -43.781]],
  steps: [
    { text: 'Siga por Rua A', icon: 'up', lat: -20.665, lng: -43.786 },
    { text: 'Vire à direita em Rua B', icon: 'turnRight', lat: -20.66, lng: -43.786 },
    { text: 'Você chegou', icon: 'pin', lat: -20.66, lng: -43.781 },
  ],
};
const t = track(route);

test('acha a próxima instrução, o que falta e a direção', () => {
  const p = progress(t, { lat: -20.663, lng: -43.78605 });
  assert.equal(p.step, 1);
  assert.ok(Math.abs(p.toStep - 334) < 3 && p.off < 10 && Math.round(p.bearing) === 0, JSON.stringify(p));
  const turned = progress(t, { lat: -20.66, lng: -43.783 }, p.done);
  assert.equal(turned.step, 2);
  assert.equal(Math.round(turned.bearing), 90);
  assert.ok(turned.seconds < p.seconds);
});

test('percebe quando saiu do caminho', () => {
  assert.ok(progress(t, { lat: -20.663, lng: -43.784 }).off > 60);
});

test('ida e volta pela mesma rua não pula para a volta', () => {
  const back = track({ ...route, line: [[-20.665, -43.786], [-20.655, -43.786], [-20.6650001, -43.786]], steps: [route.steps[0]] });
  assert.ok(progress(back, { lat: -20.664, lng: -43.786 }, 100).done < 200);
  assert.ok(progress(back, { lat: -20.664, lng: -43.786 }, 2000).done > 2000);
});

test('fala uma vez antes da curva e uma vez em cima dela', () => {
  const said = new Set<string>();
  const say = (lat: number, lng = -43.786) => speech(t, progress(t, { lat, lng }), said);
  assert.equal(say(-20.665), 'Siga por Rua A');
  assert.equal(say(-20.664), null);
  assert.equal(say(-20.6618), 'Em 200 metros, vire à direita em Rua B');
  assert.equal(say(-20.6615), null);
  assert.equal(say(-20.6603), 'Vire à direita em Rua B');
  assert.equal(say(-20.6602), null);
  assert.equal(say(-20.66, -43.7813), 'Você está chegando');
});

test('distância da instrução', () => {
  assert.deepEqual([8, 34, 1240].map(stepText), ['Agora', '30 m', '1,2 km']);
});

test('segue para a mesma parada até ela terminar', () => {
  const stop = (kind: Stop['kind'], ...rides: string[]): Stop => ({ kind, rides, point: null });
  const [a, b] = [stop('dropoff', 'a'), stop('dropoff', 'b')];
  assert.equal(holdStop([b, a], a), a);
  assert.equal(holdStop([b], a), b);
  assert.equal(holdStop([b, a], null, 'a'), a);
  // Um dos dois pedidos da loja foi liberado: ainda falta o outro.
  assert.equal(holdStop([stop('dropoff', 'a'), stop('pickup', 'b')], stop('pickup', 'a', 'b'))?.kind, 'pickup');
  assert.equal(holdStop([], a), null);
});
