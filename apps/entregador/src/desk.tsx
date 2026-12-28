import { useSession, api } from '@hunger/shared';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { AppState } from 'react-native';

import { useCourier } from './courier';
import { nextRinging } from './ride-bell-rules';
import type { Desk, Ride } from './types';

const EVERY = 8000;
type Value = { desk: Desk | null; failed: boolean; reload: () => Promise<void>; ringing: string[]; hush: () => void };
const Context = createContext<Value | null>(null);

/** Corridas que ainda pedem uma viagem: as aceitas e as que voltam para a loja. */
export const onRoad = (desk: Desk | null): Ride[] => (desk ? [...desk.mine, ...(desk.closed ?? []).filter((r) => r.result?.goods === 'return')] : []);

/** Corridas em uma leitura só para todas as abas. `ringing` são as corridas novas que ainda tocam o sino (ride-bell.tsx). */
export function DeskProvider({ children }: { children: ReactNode }) {
  const { account } = useSession();
  const { profile, reload: reloadProfile } = useCourier();
  const works = !!account && !!profile?.can_work;
  const [desk, setDesk] = useState<Desk | null>(null);
  const [failed, setFailed] = useState(false);
  const known = useRef<Set<string> | null>(null);
  const turn = useRef(0);
  const [ringing, setRinging] = useState<string[]>([]);
  const hush = useCallback(() => setRinging([]), []);

  const reload = useCallback(async () => {
    if (!works) return;
    // Resposta antiga que chega depois de uma mais nova é ignorada.
    const mine = ++turn.current;
    try {
      const next = await api<Desk>('/courier/rides');
      if (mine !== turn.current) return;
      const before = known.current;
      setRinging((now) => nextRinging(now, before, next));
      known.current = new Set(next.available.map((r) => r.id));
      setDesk(next);
      setFailed(false);
    } catch {
      if (mine !== turn.current) return;
      setFailed(true);
      reloadProfile();
    }
  }, [works, reloadProfile]);

  useEffect(() => {
    if (!works) {
      turn.current++;
      known.current = null;
      setDesk(null);
      setRinging([]);
      return;
    }
    reload();
    const timer = setInterval(() => AppState.currentState === 'active' && reload(), EVERY);
    const listener = AppState.addEventListener('change', (next) => next === 'active' && reload());
    return () => {
      clearInterval(timer);
      listener.remove();
    };
  }, [works, reload]);

  const value = useMemo(() => ({ desk, failed, reload, ringing, hush }), [desk, failed, reload, ringing, hush]);
  return <Context.Provider value={value}>{children}</Context.Provider>;
}

export function useDesk(): Value {
  const value = useContext(Context);
  if (!value) throw new Error('DeskProvider ausente');
  return value;
}
