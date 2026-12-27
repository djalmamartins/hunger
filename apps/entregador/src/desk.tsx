import { useSession, api } from '@hunger/shared';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { AppState, Vibration } from 'react-native';

import { useCourier } from './courier';
import type { Desk } from './types';

const EVERY = 8000;
type Value = { desk: Desk | null; failed: boolean; reload: () => Promise<void> };
const Context = createContext<Value | null>(null);

/** Corridas em uma leitura só para todas as abas. Corrida que não estava na lista faz o celular vibrar. */
export function DeskProvider({ children }: { children: ReactNode }) {
  const { account } = useSession();
  const { profile, reload: reloadProfile } = useCourier();
  const approved = !!account && profile?.status === 'approved';
  const [desk, setDesk] = useState<Desk | null>(null);
  const [failed, setFailed] = useState(false);
  const known = useRef<Set<string> | null>(null);
  const turn = useRef(0);

  const reload = useCallback(async () => {
    if (!approved) return;
    // Resposta antiga que chega depois de uma mais nova é ignorada.
    const mine = ++turn.current;
    try {
      const next = await api<Desk>('/courier/rides');
      if (mine !== turn.current) return;
      if (known.current && next.available.some((r) => !known.current!.has(r.id))) Vibration.vibrate([0, 500, 200, 500]);
      known.current = new Set(next.available.map((r) => r.id));
      setDesk(next);
      setFailed(false);
    } catch {
      if (mine !== turn.current) return;
      setFailed(true);
      reloadProfile();
    }
  }, [approved, reloadProfile]);

  useEffect(() => {
    if (!approved) {
      turn.current++;
      known.current = null;
      setDesk(null);
      return;
    }
    reload();
    const timer = setInterval(() => AppState.currentState === 'active' && reload(), EVERY);
    const listener = AppState.addEventListener('change', (next) => next === 'active' && reload());
    return () => {
      clearInterval(timer);
      listener.remove();
    };
  }, [approved, reload]);

  const value = useMemo(() => ({ desk, failed, reload }), [desk, failed, reload]);
  return <Context.Provider value={value}>{children}</Context.Provider>;
}

export function useDesk(): Value {
  const value = useContext(Context);
  if (!value) throw new Error('DeskProvider ausente');
  return value;
}
