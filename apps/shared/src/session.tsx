import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { Platform } from 'react-native';

import { api, ApiError, setSignedOutHandler, setToken } from './api';
import { tokenStore } from './storage';

export type Account = { name: string; email: string; phone: string; courier: string | null };
type Signed = { token: string; user: Account };
export type Registration = { name: string; email: string; phone: string; password: string; terms: boolean };

type Session = {
  ready: boolean;
  account: Account | null;
  /** Devolve o desafio quando a conta usa verificação em duas etapas. */
  signIn: (email: string, password: string) => Promise<string | null>;
  confirmCode: (challenge: string, code: string) => Promise<void>;
  register: (data: Registration) => Promise<void>;
  signOut: () => Promise<void>;
  closeAccount: (password: string) => Promise<void>;
};

const Context = createContext<Session | null>(null);
const device = Platform.select({ ios: 'iPhone', android: 'Android', default: 'Navegador' });

export function SessionProvider({ children }: { children: ReactNode }) {
  const [ready, setReady] = useState(false);
  const [account, setAccount] = useState<Account | null>(null);

  const drop = useCallback(() => {
    setToken(null);
    setAccount(null);
    tokenStore.clear().catch(() => {});
  }, []);

  useEffect(() => {
    setSignedOutHandler(drop);
    (async () => {
      const saved = await tokenStore.read().catch(() => null);
      if (saved) {
        setToken(saved);
        const load = async () => setAccount(await api<Account>('/me'));
        try {
          await load();
        } catch (error) {
          // Sem internet a conta continua: tenta outra vez até conseguir. Token recusado já foi apagado pela API.
          if (!(error instanceof ApiError) || error.code !== 'unauthenticated') {
            const retry = setInterval(() => load().then(() => clearInterval(retry), (e) => e instanceof ApiError && e.code === 'unauthenticated' && clearInterval(retry)), 5000);
          }
        }
      }
      setReady(true);
    })();
  }, [drop]);

  const value = useMemo<Session>(() => {
    const enter = async (signed: Signed) => {
      setToken(signed.token);
      await tokenStore.write(signed.token).catch(() => {});
      setAccount(signed.user);
    };
    return {
      ready,
      account,
      signIn: async (email, password) => {
        const result = await api<Signed | { challenge: string }>('/auth/login', { email, password, device });
        if ('challenge' in result) return result.challenge;
        await enter(result);
        return null;
      },
      confirmCode: async (challenge, code) => enter(await api<Signed>('/auth/two-factor', { challenge, code, device })),
      register: async (data) => enter(await api<Signed>('/auth/register', { ...data, device })),
      signOut: async () => {
        await api('/auth/logout', {}).catch(() => {});
        drop();
      },
      closeAccount: async (password) => {
        await api('/me/close', { password });
        drop();
      },
    };
  }, [ready, account, drop]);

  return <Context.Provider value={value}>{children}</Context.Provider>;
}

export function useSession(): Session {
  const session = useContext(Context);
  if (!session) throw new Error('SessionProvider ausente');
  return session;
}
