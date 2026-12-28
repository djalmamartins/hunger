import { api, useSession } from '@hunger/shared';
import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { AppState } from 'react-native';

import type { Profile } from './types';

type Value = { profile: Profile | null; failed: boolean; reload: () => Promise<void>; setProfile: (p: Profile) => void };
const Context = createContext<Value | null>(null);

/** Inscrição e situação do entregador. Enquanto está em análise, confere de tempos em tempos se já foi aprovado. */
export function CourierProvider({ children }: { children: ReactNode }) {
  const { account } = useSession();
  const email = account?.email;
  const [state, setState] = useState<{ email?: string; profile: Profile | null; failed: boolean }>({ profile: null, failed: false });
  const setProfile = useCallback((profile: Profile) => setState({ email, profile, failed: false }), [email]);
  const reload = useCallback(async () => {
    if (!email) return;
    await api<Profile>('/courier').then(setProfile, () => setState((s) => ({ ...s, email, profile: s.email === email ? s.profile : null, failed: true })));
  }, [email, setProfile]);

  const profile = email && state.email === email ? state.profile : null;
  const waiting = profile?.status === 'pending';
  useEffect(() => {
    reload();
    const listener = AppState.addEventListener('change', (next) => next === 'active' && reload());
    return () => listener.remove();
  }, [reload]);
  useEffect(() => {
    if (!waiting) return;
    const timer = setInterval(reload, 30_000);
    return () => clearInterval(timer);
  }, [waiting, reload]);

  const value = useMemo(() => ({ profile, failed: state.failed, reload, setProfile }), [profile, state.failed, reload, setProfile]);
  return <Context.Provider value={value}>{children}</Context.Provider>;
}

/** Recebe corrida do Hunger: só então a posição serve para escolher quem está mais perto da loja. */
export const roams = (profile: Profile | null) => profile?.status === 'approved' && profile.other_stores;

export function useCourier(): Value {
  const value = useContext(Context);
  if (!value) throw new Error('CourierProvider ausente');
  return value;
}
