// Gera a abertura do Hunger (Lottie, 60 quadros por segundo) a partir dos traços da logo aprovada.
// Uso: node scripts/opening.mjs
import { writeFileSync } from 'node:fs';

const YELLOW = '#FFC400', WHITE = '#FFFFFF', GRAPHITE = '#171717';
const SIZE = 720, FPS = 60, END = 114;

const LETTERS = {
  h: 'M122 65H227.5V210A171 169 0 0 1 468 364V550H366.5V365A69.5 70 0 0 0 227.5 365V550H122Z',
  n: 'M907 364A171 169 0 0 1 1249 364V550H1147.5V365A69.5 70 0 0 0 1008.5 365V550H907V364Z',
  g: 'M1264.5 377A184.5 181 0 0 1 1633.5 377V557A184.5 181 0 0 1 1449 738A174 181 0 0 1 1278 590H1379A79 78 0 0 0 1528.5 565V535A184.5 181 0 0 1 1264.5 377ZM1369 376A79.5 82 0 0 0 1528 376A79.5 82 0 0 0 1369 376Z',
  e: 'M2016 410H1757A81 86 0 0 0 1904 434L2005.2 446A183 181 0 1 1 2016 410ZM1760 340H1912A79 72 0 0 0 1760 340Z',
  r: 'M2040 550V372A172 171 0 0 1 2212 201H2249V305H2221A82 78 0 0 0 2138.5 383V550Z',
};

const round = (n) => Math.round(n * 1000) / 1000;
const rgb = (hex) => [1, 3, 5].map((i) => Math.round((parseInt(hex.slice(i, i + 2), 16) / 255) * 1e5) / 1e5).concat(1);

/** Arco do SVG em curvas de Bézier. */
function arc([x1, y1], rx, ry, large, sweep, [x2, y2]) {
  const dx = (x1 - x2) / 2, dy = (y1 - y2) / 2;
  const fit = Math.max(1, Math.sqrt((dx / rx) ** 2 + (dy / ry) ** 2));
  rx *= fit; ry *= fit;
  const den = (rx * dy) ** 2 + (ry * dx) ** 2;
  const k = (large === sweep ? -1 : 1) * Math.sqrt(Math.max(0, ((rx * ry) ** 2 - den) / den));
  const cx = (k * rx * dy) / ry, cy = (-k * ry * dx) / rx;
  const mx = cx + (x1 + x2) / 2, my = cy + (y1 + y2) / 2;
  const start = Math.atan2((dy - cy) / ry, (dx - cx) / rx);
  let turn = Math.atan2((-dy - cy) / ry, (-dx - cx) / rx) - start;
  if (sweep && turn < 0) turn += 2 * Math.PI;
  if (!sweep && turn > 0) turn -= 2 * Math.PI;
  const parts = Math.ceil(Math.abs(turn) / (Math.PI / 2) - 1e-6);
  const step = turn / parts, h = (4 / 3) * Math.tan(step / 4);
  return Array.from({ length: parts }, (_, i) => {
    const a = start + i * step, b = a + step;
    const at = (t) => [mx + rx * Math.cos(t), my + ry * Math.sin(t)];
    const p = at(a), q = i === parts - 1 ? [x2, y2] : at(b);
    return [[p[0] - h * rx * Math.sin(a), p[1] + h * ry * Math.cos(a)], [q[0] + h * rx * Math.sin(b), q[1] - h * ry * Math.cos(b)], q];
  });
}

/** Traço SVG (M L H V C A Z) em formas do Lottie. */
function shapes(d) {
  const out = [];
  let pts, pos;
  const add = (c1, c2, p) => { pts.at(-1).o = c1; pts.push({ p, i: c2, o: p }); pos = p; };
  for (const [, cmd, raw] of d.matchAll(/([MLHVCAZ])([^MLHVCAZ]*)/g)) {
    const n = (raw.match(/-?[\d.]+/g) ?? []).map(Number);
    if (cmd === 'M') { pos = n; pts = [{ p: n, i: n, o: n }]; out.push(pts); }
    if (cmd === 'L') add(pos, n, n);
    if (cmd === 'H') add(pos, [n[0], pos[1]], [n[0], pos[1]]);
    if (cmd === 'V') add(pos, [pos[0], n[0]], [pos[0], n[0]]);
    if (cmd === 'C') for (let i = 0; i < n.length; i += 6) add(n.slice(i, i + 2), n.slice(i + 2, i + 4), n.slice(i + 4, i + 6));
    if (cmd === 'A') for (const [a, b, p] of arc(pos, n[0], n[1], n[3], n[4], n.slice(5))) add(a, b, p);
  }
  return out.map((list) => {
    const first = list[0], last = list.at(-1);
    if (list.length > 1 && Math.hypot(first.p[0] - last.p[0], first.p[1] - last.p[1]) < 0.01) { first.i = last.i; list.pop(); }
    const rel = (key) => list.map((q) => [round(q[key][0] - q.p[0]), round(q[key][1] - q.p[1])]);
    return { c: true, v: list.map((q) => q.p.map(round)), i: rel('i'), o: rel('o') };
  });
}

// Curvas de tempo: [saída, chegada]
const EASE = { soft: [[0.4, 0], [0.2, 1]], out: [[0.1, 0.7], [0.2, 1]], in: [[0.6, 0], [0.9, 0.5]], io: [[0.65, 0], [0.35, 1]] };
const still = (k) => ({ a: 0, k });
/** Quadros-chave: [quadro, valor, curva até o próximo]. */
function keys(list, wrap = (v) => v) {
  return { a: 1, k: list.map(([t, v, ease = 'soft'], i) => {
    if (i === list.length - 1) return { t, s: wrap(v) };
    const [a, b] = EASE[ease];
    return { t, s: wrap(v), o: { x: [a[0]], y: [a[1]] }, i: { x: [b[0]], y: [b[1]] } };
  }) };
}
// Posição e forma usam curva simples, sem lista por eixo.
const flat = (prop) => { prop.k.forEach((k) => { for (const s of ['o', 'i']) if (k[s]) k[s] = { x: k[s].x[0], y: k[s].y[0] }; }); return prop; };
const position = (list) => flat(keys(list, ([x, y]) => [x, y, 0]));
const morph = (list) => flat(keys(list, (v) => [v]));
const scale = (list) => { const p = keys(list, ([x, y]) => [x, y, 100]); p.k.forEach((k) => { for (const s of ['o', 'i']) if (k[s]) k[s] = { x: Array(3).fill(k[s].x[0]), y: Array(3).fill(k[s].y[0]) }; }); return p; };
const color = (list) => keys(list, rgb);
const numbers = (list) => keys(list, (v) => [v]);

const path = (ks) => ({ ty: 'sh', ks });
const fill = (c, rule = 1) => ({ ty: 'fl', c: typeof c === 'string' ? still(rgb(c)) : c, o: still(100), r: rule });
const group = (items, nm) => ({ ty: 'gr', nm, it: [...items, { ty: 'tr', p: still([0, 0]), a: still([0, 0]), s: still([100, 100]), r: still(0), o: still(100) }] });
const layers = [];
function layer(nm, { ks = {}, parent, from = 0, to = END, ...rest }) {
  const ind = layers.length + 1;
  layers.push({ ddd: 0, ind, ty: rest.shapes ? 4 : 3, nm, sr: 1, ip: from, op: to, st: 0, bm: 0, ...(parent ? { parent } : {}),
    ks: { o: still(100), r: still(0), p: still([0, 0, 0]), a: still([0, 0, 0]), s: still([100, 100, 100]), ...ks }, ...rest });
  return ind;
}

// Tempos
const BITE = 20, TINT = 40, SOLID = 54, MORPH = 56, PULL = 68, SPELL = 74;

// Câmera: começa grande no hambúrguer e recua até a logo inteira ficar no centro.
const FINAL = (480 / 2127) * 100;
const camera = layer('camera', { ks: {
  a: position([[0, [689.5, 338]], [PULL, [689.5, 338], 'io'], [PULL + 24, [1185.5, 401.5]]]),
  p: still([SIZE / 2, SIZE / 2, 0]),
  s: scale([[0, [62, 62]], [PULL, [62, 62], 'io'], [PULL + 24, [FINAL, FINAL]]]),
} });
// Corpo: antecipa, leva o tranco da mordida e assenta. O apoio fica na base do lanche.
const FOOT = [689.5, 548, 0];
const body = layer('corpo', { parent: camera, ks: {
  a: still(FOOT),
  p: position([[0, FOOT], [BITE - 2, FOOT, 'out'], [BITE + 3, [689.5, 572]], [BITE + 14, FOOT], [END, FOOT]]),
  r: numbers([[0, 0], [BITE - 2, 0, 'out'], [BITE + 3, -4], [BITE + 11, 2.5], [BITE + 18, 0], [END, 0]]),
  s: scale([[0, [100, 100]], [9, [106, 93]], [BITE - 2, [95, 108], 'out'], [BITE + 3, [109, 89]], [BITE + 11, [97, 103]], [BITE + 18, [100, 100]],
    [MORPH, [100, 100]], [MORPH + 7, [106, 93]], [MORPH + 13, [97, 104]], [MORPH + 19, [100, 100]], [END, [100, 100]]]),
} });

// Mordida: seis marcas de dente. Os mesmos pontos viram depois a curva limpa do "u".
const half = (n) => 1379 - n;
const mirror = ([x, y]) => [half(x), y];
const DOME = [[480, 300], [480, 185], [575, 130], [689.5, 130]];
const lerp = (a, b, t) => a.map((v, i) => v + (b[i] - v) * t);
const T = 0.62;
const [d1, d2, d3] = [0, 1, 2].map((i) => lerp(DOME[i], DOME[i + 1], T));
const e1 = lerp(d1, d2, T), e2 = lerp(d2, d3, T), LIP = lerp(e1, e2, T);
const bite = [ // [controle 1, controle 2, ponto] da borda esquerda até o meio
  [[LIP[0] - 16, LIP[1] + 34], [566, 228], [592, 236]],
  [[572, 266], [586, 318], [622, 322]],
  [[616, 362], [656, 392], [689.5, 372]],
];
const cavity = (left) => {
  const right = left.map(([a, b], i) => [mirror(b), mirror(a), mirror(i ? left[i - 1][2] : LIP)]).reverse();
  return [...left, ...right];
};
const curve = (list) => list.map((seg) => `C${seg.flat().map(round).join(' ')}`).join('');
const pt = (p) => p.map(round).join(' ');

const bitten = shapes(`M${pt(LIP)}${curve(cavity(bite))}`
  + `C${pt(mirror(e1))} ${pt(mirror(d1))} 899 300C899 340 899 390 899 432C899 540 866 548 689.5 548C513 548 480 540 480 432C480 390 480 340 480 300C${pt(d1)} ${pt(e1)} ${pt(LIP)}Z`)[0];
// A forma final é a do "u" aprovado, com pontos extras nas retas para casar com a do lanche.
const k = 0.5523;
const uLeft = arc([498.5, 226], 240, 240, 0, 0, [600, 302])[0];
const clean = [
  uLeft,
  [[600, 324], [600, 348], [600, 370]],
  [[600, 370 + 91.5 * k], [689.5 - 89.5 * k, 461.5], [689.5, 461.5]],
];
const cavityClean = (() => {
  const right = clean.map(([a, b], i) => [mirror(b), mirror(a), mirror(i ? clean[i - 1][2] : [498.5, 226])]).reverse();
  return [...clean, ...right];
})();
const letterU = shapes(`M498.5 226${curve(cavityClean)}C880.5 250 880.5 275 880.5 300C880.5 325 880.5 349 880.5 373C880.5 ${373 + 184.5 * k} ${689.5 + 191 * k} 557.5 689.5 557.5C${689.5 - 191 * k} 557.5 498.5 ${373 + 184.5 * k} 498.5 373C498.5 349 498.5 325 498.5 300C498.5 275 498.5 250 498.5 226Z`)[0];
if (bitten.v.length !== letterU.v.length) throw new Error(`pontos diferentes: ${bitten.v.length} e ${letterU.v.length}`);

// Camadas de cima para baixo.
// O "u": nasce com o contorno do lanche mordido e termina no traço da logo.
layer('u', { parent: body, from: TINT + 6, ks: { o: numbers([[TINT + 6, 0], [SOLID, 100], [END, 100]]) }, shapes: [group([
  path(morph([[TINT + 6, bitten], [MORPH, bitten, 'io'], [MORPH + 15, letterU], [END, letterU]])), fill(YELLOW)])] });

const CENTER = { h: 295, n: 1078, g: 1449, e: 1833, r: 2144 };
['n', 'h', 'g', 'e', 'r'].forEach((name, i) => {
  const t = SPELL + i * 4, x = CENTER[name], from = x + (x < 689.5 ? 150 : -150);
  layer(name, { parent: camera, from: t, ks: {
    a: still([x, 550, 0]),
    p: position([[t, [from, 550], 'out'], [t + 15, [x, 550]], [END, [x, 550]]]),
    o: numbers([[t, 0], [t + 7, 100], [END, 100]]),
    s: scale([[t, [55, 55], 'out'], [t + 10, [105, 105]], [t + 17, [100, 100]], [END, [100, 100]]]),
  }, shapes: [group([...shapes(LETTERS[name]).map((s) => path(still(s))), fill(WHITE, 2)], name)] });
});

// Migalhas
[[600, 210, -250, -120, 17, '#E8963A'], [655, 180, -110, -230, 12, '#F4B15C'], [730, 180, 120, -250, 15, '#E8963A'], [785, 215, 260, -130, 12, '#7DB63E'],
  [620, 250, -300, 20, 10, '#7A4327'], [770, 250, 310, 0, 14, '#F4B15C'], [690, 170, 10, -290, 9, '#FFF1CF'], [745, 210, 190, -200, 8, '#E5432D']]
  .forEach(([x, y, dx, dy, r, c], i) => {
    const t = BITE + 1, end = t + 24 + (i % 3) * 3;
    layer(`migalha ${i + 1}`, { parent: camera, from: t, to: end, ks: {
      p: position([[t, [x, y], 'out'], [t + 11, [x + dx * 0.75, y + dy], 'in'], [end, [x + dx, y + dy + 260]]]),
      r: numbers([[t, 0, 'out'], [end, dx]]),
      o: numbers([[t, 100], [end - 8, 100], [end, 0]]),
    }, shapes: [group([{ ty: 'rc', p: still([0, 0]), s: still([r * 2, r * 1.6]), r: still(r * 0.6) }, fill(c)])] });
  });

// Cobertura da cor do fundo que faz a mordida no lanche.
const cover = shapes(`M${pt(LIP)}${curve(cavity(bite))}L${pt([half(LIP[0]) + 30, 70])}L${pt([LIP[0] - 30, 70])}Z`)[0];
layer('mordida', { parent: body, from: BITE, to: SOLID, ks: {
  a: still([689.5, 90, 0]), p: position([[BITE, [689.5, 20], 'out'], [BITE + 3, [689.5, 90]], [SOLID, [689.5, 90]]]),
}, shapes: [group([path(still(cover)), fill(GRAPHITE)])] });

// Hambúrguer, de cima para baixo. A cor sobe da base até o topo.
const DOMED = 'M480 300C480 185 575 130 689.5 130C804 130 899 185 899 300C899 310 892 316 882 316H497C487 316 480 310 480 300Z';
const seeds = [[570, 212, -28], [628, 178, -12], [700, 164, 4], [765, 184, 18], [820, 226, 32], [665, 224, -8], [742, 234, 10], [602, 254, -20]];
seeds.forEach(([x, y, r], i) => layer(`gergelim ${i + 1}`, { parent: body, to: SOLID, ks: { p: still([x, y, 0]), r: still(r) },
  shapes: [group([{ ty: 'el', p: still([0, 0]), s: still([24, 14]) }, fill(color([[0, '#FFF1CF'], [TINT + 6, '#FFF1CF'], [SOLID, YELLOW]]))])] }));
const slab = (nm, c, d, delay) => layer(nm, { parent: body, to: SOLID, shapes: [group([...shapes(d).map((s) => path(still(s))),
  fill(color([[0, c], [TINT + delay, c], [TINT + delay + 8, YELLOW], [SOLID, YELLOW]]))], nm)] });
slab('brilho', '#F3AE58', 'M506 268C512 200 582 158 668 154C600 172 548 210 532 268C528 282 505 282 506 268Z', 6);
slab('pão de cima', '#E8963A', DOMED, 6);
slab('alface', '#7DB63E', 'M476 312H903C918 322 914 342 898 344C880 346 874 334 856 334C836 334 834 356 812 356C790 356 788 336 766 336C744 336 742 358 718 358C694 358 692 338 668 338C646 338 644 358 620 358C598 358 596 336 574 336C554 336 552 354 532 354C514 354 508 340 490 344C468 346 461 324 476 312Z', 4);
slab('queijo', '#FFC400', 'M484 366H895C880 372 862 374 848 379C822 388 814 424 796 424C778 424 770 386 744 382H640C622 384 618 408 602 408C586 408 580 384 560 380C534 376 506 374 484 366Z', 3);
slab('tomate', '#E5432D', 'M494 340H885C897 340 899 366 885 368H494C480 366 482 340 494 340Z', 3);
slab('carne', '#7A4327', 'M494 370H885C912 370 912 436 885 436H494C467 436 467 370 494 370Z', 2);
slab('pão de baixo', '#E8963A', 'M494 440H885C894 440 899 444 899 452C899 515 860 548 800 548H579C519 548 480 515 480 452C480 444 485 440 494 440Z', 0);

const lottie = { v: '5.7.4', fr: FPS, ip: 0, op: END, w: SIZE, h: SIZE, nm: 'Abertura Hunger', ddd: 0, assets: [], layers, markers: [] };
const out = process.argv[2] ?? new URL('../shared/assets/opening.json', import.meta.url);
writeFileSync(out, JSON.stringify(lottie));
console.log(`${layers.length} camadas, ${END / FPS} s`);
