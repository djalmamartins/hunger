import { LiveMap, usePlaces, type Pin, type Point } from '@hunger/shared';

import { useSharing } from './sharing';
import { planStops, type Stop } from './stops';
import type { Ride } from './types';

const key = (id: string, kind: Stop['kind']) => `${kind} ${id}`;

/** Paradas em ordem, com os pontos marcados ou, na falta deles, achados pelo endereço. */
export function useStops(rides: Ride[]): Stop[] {
  const { me } = useSharing();
  const text = (r: Ride, address: string | null, district: string | null) => (address ? [address, district, `${r.store.city}, ${r.store.state}, Brasil`].filter(Boolean).join(', ') : null);
  const points = usePlaces(
    rides.flatMap((r) => [
      { key: key(r.id, 'pickup'), known: r.store.point, text: text(r, r.store.address, r.store.district) },
      { key: key(r.id, 'dropoff'), known: r.customer.point, text: text(r, r.customer.address, r.customer.district) },
    ]),
  );
  return planStops(rides, me, (id, kind) => points[key(id, kind === 'return' ? 'pickup' : kind)] ?? null);
}

/** Todas as paradas no mapa, com a próxima em amarelo e a posição do entregador. */
export function StopsMap({ stops, label }: { stops: Stop[]; label: (stop: Stop, index: number) => string }) {
  const { state, me } = useSharing();
  const pins = stops.flatMap((s, i): Pin[] => (s.point ? [{ id: `${s.kind} ${s.rides[0]}`, point: s.point as Point, icon: s.kind === 'dropoff' ? 'home' : 'store', label: label(s, i), dark: i > 0 }] : []));
  return <LiveMap pins={pins} also={me} me={state === 'on'} height={300} />;
}
