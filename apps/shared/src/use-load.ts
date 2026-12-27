import { useFocusEffect } from 'expo-router';
import { useCallback, useRef, useState } from 'react';
import { AppState } from 'react-native';

import { api, errorText } from './api';

/**
 * Lê um endereço da API quando a tela aparece e, com `every`, repete enquanto ela estiver aberta e o aplicativo em uso.
 * Uma falha depois da primeira leitura mantém o que já estava na tela.
 */
export function useLoad<T>(path: string | null, every?: number) {
  const [state, setState] = useState<{ path: string | null; data: T | null; error: string | null }>({ path, data: null, error: null });
  const [refreshing, setRefreshing] = useState(false);
  const current = useRef(path);
  current.current = path;

  const load = useCallback(async () => {
    if (!path) return;
    try {
      const data = await api<T>(path);
      if (current.current === path) setState({ path, data, error: null });
    } catch (error) {
      if (current.current === path) setState((s) => ({ path, data: s.path === path ? s.data : null, error: errorText(error) }));
    }
  }, [path]);

  useFocusEffect(
    useCallback(() => {
      load();
      const timer = every ? setInterval(() => AppState.currentState === 'active' && load(), every) : undefined;
      const listener = AppState.addEventListener('change', (next) => next === 'active' && load());
      return () => {
        clearInterval(timer);
        listener.remove();
      };
    }, [load, every]),
  );

  const refresh = useCallback(async () => {
    setRefreshing(true);
    await load();
    setRefreshing(false);
  }, [load]);

  const fresh = state.path === path;
  const setData = useCallback((data: T) => setState({ path, data, error: null }), [path]);
  return { data: fresh ? state.data : null, error: fresh ? state.error : null, reload: load, refresh, refreshing, setData };
}
