import { api, distance, type Point } from '@hunger/shared';
import { useEffect, useRef, useState } from 'react';

import { OFF_ROUTE, progress, track, type Directions, type Progress, type Track } from './guide';

const AGAIN = 15_000;

/** Caminho até `to`, refeito quando o entregador sai dele. O destino `key` muda quando a parada muda. */
export function useDirections(key: string | null, to: Point | null, me: Point | null) {
  const [found, setFound] = useState<{ key: string; track: Track } | null>(null);
  const [failed, setFailed] = useState(false);
  const last = useRef<{ key: string; at: number; from: Point; ok: boolean } | null>(null);
  const busy = useRef(false);
  const done = useRef(0);
  const [tick, setTick] = useState(0);

  const current = found && found.key === key ? found.track : null;
  const now: Progress | null = current && me ? progress(current, me, done.current) : null;
  useEffect(() => {
    if (now) done.current = now.done;
  });

  const off = !!now && now.off > OFF_ROUTE;
  useEffect(() => {
    if (!key || !to || !me || busy.current) return;
    const p = last.current;
    if (p?.key === key) {
      if (Date.now() - p.at < AGAIN) return;
      // Parado fora da rua, pedir de novo daria o mesmo caminho.
      if (p.ok && !(off && distance(p.from, me) > 30)) return;
    }
    busy.current = true;
    api<Directions>('/courier/directions', { from: { lat: me.lat, lng: me.lng }, to: { lat: to.lat, lng: to.lng } })
      .then((d) => {
        done.current = 0;
        last.current = { key, at: Date.now(), from: me, ok: true };
        setFound({ key, track: track(d) });
        setFailed(false);
      })
      .catch(() => {
        last.current = { key, at: Date.now(), from: me, ok: false };
        setFailed(true);
      })
      .finally(() => {
        busy.current = false;
        // A parada pode ter mudado durante o pedido.
        setTick((n) => n + 1);
      });
  }, [key, to, me, off, tick]);
  useEffect(() => {
    if (!failed) return;
    const timer = setInterval(() => setTick((n) => n + 1), AGAIN + 1000);
    return () => clearInterval(timer);
  }, [failed]);

  return { track: current, progress: now, failed: failed && (!current || off), off };
}
