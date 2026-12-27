import { api, Button, Notice, useTheme, Text } from '@hunger/shared';
import { activateKeepAwakeAsync, deactivateKeepAwake } from 'expo-keep-awake';
import { Accuracy, getCurrentPositionAsync, getForegroundPermissionsAsync, requestForegroundPermissionsAsync, watchPositionAsync, type LocationObject } from 'expo-location';
import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { AppState, Linking, View } from 'react-native';

import { useDesk } from './desk';

const EVERY = 8000;
type State = 'unknown' | 'ask' | 'denied' | 'on';
type Value = { state: State; sharing: boolean; ask: () => Promise<void> };
const Context = createContext<Value | null>(null);

/**
 * Localização do entregador. Só é enviada entre a retirada e a entrega, com o aplicativo aberto; o servidor recusa fora disso.
 * Antes da permissão do sistema, o próprio aplicativo explica quem vai ver.
 */
export function SharingProvider({ children }: { children: ReactNode }) {
  const { desk } = useDesk();
  const [state, setState] = useState<State>('unknown');
  const [sent, setSent] = useState(false);
  const riding = !!desk?.mine.length;
  const delivering = !!desk?.mine.some((r) => r.status === 'delivering');

  const check = useCallback(async () => {
    const p = await getForegroundPermissionsAsync().catch(() => null);
    setState(p?.granted ? 'on' : p?.canAskAgain ? 'ask' : 'denied');
  }, []);
  useEffect(() => {
    if (!riding) return;
    check();
    // Quem liberou nos ajustes do celular volta para cá.
    const listener = AppState.addEventListener('change', (next) => next === 'active' && check());
    return () => listener.remove();
  }, [riding, check]);

  const ask = useCallback(async () => {
    if (state === 'denied') return void Linking.openSettings();
    await requestForegroundPermissionsAsync().catch(() => null);
    await check();
  }, [state, check]);

  const active = delivering && state === 'on';
  useEffect(() => {
    if (!active) return;
    let last: LocationObject | null = null;
    let stopped = false;
    let watch: { remove: () => void } | null = null;
    const send = () => {
      if (!last || AppState.currentState !== 'active') return;
      const { latitude: lat, longitude: lng, accuracy } = last.coords;
      api('/courier/position', { lat, lng, accuracy }).then(() => stopped || setSent(true), () => stopped || setSent(false));
    };
    watchPositionAsync({ accuracy: Accuracy.High, timeInterval: 4000, distanceInterval: 0 }, (position) => {
      const first = !last;
      last = position;
      if (first) send();
    }).then((w) => (stopped ? w.remove() : (watch = w)), () => check());
    const timer = setInterval(send, EVERY);
    // Posição de antes de sair do aplicativo não serve mais quando a pessoa volta.
    const listener = AppState.addEventListener('change', (next) => {
      if (next === 'background') {
        last = null;
        setSent(false);
      } else if (next === 'active' && !last) {
        // Parado, o aparelho pode demorar a mandar uma posição nova: pede uma.
        getCurrentPositionAsync({ accuracy: Accuracy.High }).then((position) => {
          if (stopped) return;
          last = position;
          send();
        }, () => {});
      }
    });
    // Com a tela apagada o envio para, então ela fica acesa durante a entrega.
    activateKeepAwakeAsync('delivery').catch(() => {});
    return () => {
      stopped = true;
      watch?.remove();
      clearInterval(timer);
      listener.remove();
      deactivateKeepAwake('delivery').catch(() => {});
      setSent(false);
    };
  }, [active, check]);

  const value = useMemo(() => ({ state, sharing: active && sent, ask }), [state, active, sent, ask]);
  return <Context.Provider value={value}>{children}</Context.Provider>;
}

export function useSharing(): Value {
  const value = useContext(Context);
  if (!value) throw new Error('SharingProvider ausente');
  return value;
}

/** Diz ao entregador, com clareza, se a posição está sendo vista e por quem. */
export function SharingCard({ delivering }: { delivering: boolean }) {
  const theme = useTheme();
  const { state, sharing, ask } = useSharing();
  if (state === 'unknown') return null;
  if (state === 'on') {
    if (!delivering) return null;
    return (
      <View accessible style={{ flexDirection: 'row', gap: 10, alignItems: 'center' }}>
        <View style={{ width: 11, height: 11, borderRadius: 6, backgroundColor: sharing ? theme.success : '#8B8D96' }} />
        <Text size={13} soft style={{ flex: 1 }}>{sharing ? 'O cliente está vendo a sua posição, só até a entrega. Se você abrir outro aplicativo, ela para de atualizar.' : 'Buscando a sua posição para mostrar ao cliente.'}</Text>
      </View>
    );
  }
  return (
    <View style={{ gap: 10 }}>
      <Notice text="Ligue a localização para se ver no mapa. Depois que você retirar o pedido, o cliente acompanha a sua posição até a entrega. Fora disso, ninguém vê." />
      <Button label={state === 'denied' ? 'Abrir os ajustes do celular' : 'Ligar localização'} icon="target" kind="quiet" onPress={ask} />
    </View>
  );
}
