import { distance, type Point } from '../../shared/src/geo.ts';

export type StopRide = { id: string; status: 'ready' | 'delivering' | 'completed' | 'cancelled'; result?: { goods: string | null } | null; store: { name: string; address: string } };
export type Stop = { kind: 'pickup' | 'dropoff' | 'return'; rides: string[]; point: Point | null };

/**
 * Ordem das paradas: sempre a mais perto de onde ele estará, sem ir ao cliente antes de retirar o pedido dele.
 * Pedido não entregue que a loja quer de volta também é parada.
 * Pedidos da mesma loja viram uma retirada só. Parada sem ponto conhecido fica para o fim, na ordem em que chegou.
 */
export function planStops(rides: StopRide[], me: Point | null, pointOf: (id: string, kind: Stop['kind']) => Point | null): Stop[] {
  const waiting: Stop[] = [];
  const dropoff = (id: string): Stop => ({ kind: 'dropoff', rides: [id], point: pointOf(id, 'dropoff') });
  const stores = new Map<string, Stop>();
  for (const r of rides) {
    if (r.status === 'delivering') waiting.push(dropoff(r.id));
    if (r.result?.goods === 'return') waiting.push({ kind: 'return', rides: [r.id], point: pointOf(r.id, 'return') });
    if (r.status !== 'ready') continue;
    const key = `${r.store.name}|${r.store.address}`;
    const same = stores.get(key);
    if (same) same.rides.push(r.id);
    else {
      const stop: Stop = { kind: 'pickup', rides: [r.id], point: pointOf(r.id, 'pickup') };
      stores.set(key, stop);
      waiting.push(stop);
    }
  }
  const plan: Stop[] = [];
  let here = me;
  while (waiting.length) {
    const from = here;
    const far = (s: Stop) => (s.point && from ? distance(from, s.point) : s.point ? 0 : Infinity);
    let next = 0;
    for (let i = 1; i < waiting.length; i++) if (far(waiting[i]) < far(waiting[next])) next = i;
    const [stop] = waiting.splice(next, 1);
    plan.push(stop);
    here = stop.point ?? here;
    if (stop.kind === 'pickup') waiting.push(...stop.rides.map(dropoff));
  }
  return plan;
}

/** Parada para onde ele está indo. Não troca no meio do caminho só porque outra ficou mais perto; `ride` é a corrida que ele escolheu ao abrir; se ela não foi entregue e volta para a loja, a volta vem primeiro. */
export function holdStop(stops: Stop[], held: Stop | null, ride?: string): Stop | null {
  const same = held && stops.find((s) => s.kind === held.kind && s.rides.some((id) => held.rides.includes(id)));
  return same || (ride && stops.find((s) => s.rides.includes(ride) && (!held || s.kind === 'return'))) || stops[0] || null;
}
