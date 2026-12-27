import { distance, type Point } from '../../shared/src/geo.ts';

export type Step = { text: string; icon: 'turnLeft' | 'turnRight' | 'uturn' | 'up' | 'pin'; lat: number; lng: number };
export type Directions = { meters: number; seconds: number; line: [number, number][]; steps: Step[] };
export type Track = Directions & { points: Point[]; along: number[]; at: number[] };
export type Progress = { off: number; done: number; left: number; seconds: number; step: number; toStep: number; bearing: number };

/** Mais longe do que isso da linha, ele saiu do caminho. Folga para o erro do GPS entre prédios. */
export const OFF_ROUTE = 60;

/** Prepara a linha: quantos metros há até cada ponto e até cada instrução. */
export function track(d: Directions): Track {
  const points = d.line.map(([lat, lng]) => ({ lat, lng }));
  const along = [0];
  for (let i = 1; i < points.length; i++) along.push(along[i - 1] + distance(points[i - 1], points[i]));
  let from = 0;
  const at = d.steps.map((s) => {
    // As instruções vêm em ordem: a busca segue adiante, para uma rua por onde se passa duas vezes não confundir.
    let best = from;
    for (let i = from; i < points.length; i++) {
      if (distance(points[i], s) < distance(points[best], s)) best = i;
      if (distance(points[best], s) < 1) break;
    }
    from = best;
    return along[best] ?? 0;
  });
  return { ...d, points, along, at };
}

/** Onde ele está na linha. `before` é quanto já tinha andado: evita pular para outro trecho que passa perto. */
export function progress(t: Track, me: Point, before = 0): Progress {
  const east = Math.cos((me.lat * Math.PI) / 180);
  type Hit = { off: number; done: number; bearing: number };
  let near: Hit | null = null;
  let any: Hit = { off: Infinity, done: 0, bearing: 0 };
  for (let i = 1; i < t.points.length; i++) {
    const [a, b] = [t.points[i - 1], t.points[i]];
    const [dx, dy] = [(b.lng - a.lng) * east, b.lat - a.lat];
    const size = dx * dx + dy * dy;
    if (!size) continue;
    const k = Math.min(1, Math.max(0, ((me.lng - a.lng) * east * dx + (me.lat - a.lat) * dy) / size));
    const hit = { off: distance(me, { lat: a.lat + dy * k, lng: a.lng + (b.lng - a.lng) * k }), done: t.along[i - 1] + (t.along[i] - t.along[i - 1]) * k, bearing: ((Math.atan2(dx, dy) * 180) / Math.PI + 360) % 360 };
    if (hit.off < any.off) any = hit;
    if (hit.done >= before - 60 && hit.done <= before + 400 && (!near || hit.off < near.off)) near = hit;
  }
  const { off, done, bearing } = near && near.off <= OFF_ROUTE / 2 ? near : any;
  const total = t.along[t.along.length - 1] ?? 0;
  const left = Math.max(0, total - done);
  const next = t.at.findIndex((m, i) => i > 0 && m > done + 5);
  const step = next < 0 ? t.steps.length - 1 : next;
  return { off, done, left, seconds: total ? (t.seconds * left) / total : 0, step, toStep: Math.max(0, (t.at[step] ?? total) - done), bearing };
}

/** Metros até a próxima instrução, de 10 em 10. */
export const stepText = (meters: number) => (meters < 15 ? 'Agora' : meters < 995 ? `${Math.round(meters / 10) * 10} m` : `${(meters / 1000).toFixed(1).replace('.', ',')} km`);
export const minutesText = (seconds: number) => `${Math.max(1, Math.round(seconds / 60))} min`;

/** O que falar agora: um aviso antes da curva e outro em cima dela, cada um uma vez só (`said` guarda o que já foi dito). */
export function speech(t: Track, p: Progress, said: Set<string>): string | null {
  const step = t.steps[p.step];
  if (!step) return null;
  const once = (key: string, text: string) => (said.has(key) ? null : (said.add(key), text));
  if (p.toStep <= 50) {
    said.add(`${p.step} longe`);
    return once(`${p.step} perto`, step.icon === 'pin' ? 'Você está chegando' : step.text);
  }
  if (p.toStep <= 250) {
    said.add('início');
    return once(`${p.step} longe`, step.icon === 'pin' ? `Seu destino está a ${Math.round(p.toStep / 50) * 50} metros` : `Em ${Math.round(p.toStep / 50) * 50} metros, ${step.text[0].toLowerCase()}${step.text.slice(1)}`);
  }
  return once('início', t.steps[0].text);
}
