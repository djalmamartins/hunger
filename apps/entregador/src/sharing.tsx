import { api, Button, Notice, useTheme, Text, type Point } from '@hunger/shared';
import { activateKeepAwakeAsync, deactivateKeepAwake } from 'expo-keep-awake';
import { Accuracy, getCurrentPositionAsync, getForegroundPermissionsAsync, requestForegroundPermissionsAsync, watchPositionAsync, type LocationObject } from 'expo-location';
import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { AppState, Linking, View } from 'react-native';

import { roams, useCourier } from './courier';
import { onRoad, useDesk } from './desk';

/** Em entrega o cliente está olhando; disponível, a posição só serve para escolher quem está perto da loja. */
const EVERY = { delivering: 8000, online: 25_000 };
type State = 'unknown' | 'ask' | 'denied' | 'on';
type Value = { state: State; sharing: boolean; me: Point | null; ask: () => Promise<void> };
const Context = createContext<Value | null>(null);

/**
 * Localização do entregador. Só é enviada enquanto ele está disponível ou em entrega, com o aplicativo aberto; o servidor recusa fora disso.
 * `me` é onde ele está, para o mapa e a ordem das paradas.
 * Antes da permissão do sistema, o próprio aplicativo explica quem vai ver.
 */
export function SharingProvider({ children }: { children: ReactNode }) {
  const { desk } = useDesk();
  const [state, setState] = useState<State>('unknown');
  const [sent, setSent] = useState(false);
  const [me, setMe] = useState<Point | null>(null);
  const { profile } = useCourier();
  // Só da equipe de uma loja: disponível, a posição não serve para nada e não é enviada.
  const online = !!desk?.online && roams(profile);
  const needed = online || !!onRoad(desk).length;
  const riding = !!onRoad(desk).length;
  const delivering = !!desk?.mine.some((r) => r.status === 'delivering');

  const check = useCallback(async () => {
    const p = await getForegroundPermissionsAsync().catch(() => null);
    setState(p?.granted ? 'on' : p?.canAskAgain ? 'ask' : 'denied');
  }, []);
  useEffect(() => {
    if (!needed) return;
    check();
    // Quem liberou nos ajustes do celular volta para cá.
    const listener = AppState.addEventListener('change', (next) => next === 'active' && check());
    return () => listener.remove();
  }, [needed, check]);

  const ask = useCallback(async () => {
    if (state === 'denied') return void Linking.openSettings();
    await requestForegroundPermissionsAsync().catch(() => null);
    await check();
  }, [state, check]);

  const active = needed && state === 'on';
  useEffect(() => {
    if (!active) return;
    let last: LocationObject | null = null;
    let stopped = false;
    let watch: { remove: () => void } | null = null;
    const send = () => {
      if (!last || AppState.currentState !== 'active') return;
      const { latitude: lat, longitude: lng, accuracy } = last.coords;
      // Indisponível, indo buscar um pedido já aceito: a posição fica só no aparelho.
      if (!online && !delivering) return;
      api('/courier/position', { lat, lng, accuracy }).then(() => stopped || setSent(true), () => stopped || setSent(false));
    };
    let shown = 0;
    // Com corrida aceita, o mapa do caminho precisa andar junto; sem ela, basta de vez em quando.
    const every = riding ? 1500 : EVERY.online;
    watchPositionAsync({ accuracy: riding ? Accuracy.BestForNavigation : Accuracy.High, timeInterval: riding ? 1500 : 4000, distanceInterval: 0 }, (position) => {
      const first = !last;
      last = position;
      if (Date.now() - shown >= every) {
        shown = Date.now();
        setMe({ lat: position.coords.latitude, lng: position.coords.longitude });
      }
      if (first) send();
    }).then((w) => (stopped ? w.remove() : (watch = w)), () => check());
    const timer = setInterval(send, delivering ? EVERY.delivering : EVERY.online);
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
          setMe({ lat: position.coords.latitude, lng: position.coords.longitude });
          send();
        }, () => {});
      }
    });
    // Com a tela apagada o envio para, então ela fica acesa durante a entrega.
    if (delivering) activateKeepAwakeAsync('delivery').catch(() => {});
    return () => {
      stopped = true;
      watch?.remove();
      clearInterval(timer);
      listener.remove();
      deactivateKeepAwake('delivery').catch(() => {});
      setSent(false);
    };
  }, [active, online, riding, delivering, check]);

  useEffect(() => {
    if (!active) setMe(null);
  }, [active]);

  const value = useMemo(() => ({ state, sharing: active && sent, me, ask }), [state, active, sent, me, ask]);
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
  const open = roams(useCourier().profile);
  if (state === 'unknown') return null;
  if (state === 'on') {
    if (!delivering) return !open ? null : <Text size={12.5} soft>Enquanto você está disponível, a sua posição serve só para chamar primeiro quem está mais perto da loja. Ela é apagada quando você fica indisponível.</Text>;
    return (
      <View accessible style={{ flexDirection: 'row', gap: 10, alignItems: 'center' }}>
        <View style={{ width: 11, height: 11, borderRadius: 6, backgroundColor: sharing ? theme.success : '#8B8D96' }} />
        <Text size={13} soft style={{ flex: 1 }}>{sharing ? 'O cliente está vendo a sua posição, só até a entrega. Se você abrir outro aplicativo, ela para de atualizar.' : 'Buscando a sua posição para mostrar ao cliente.'}</Text>
      </View>
    );
  }
  return (
    <View style={{ gap: 10 }}>
      <Notice text={`Ligue a localização para ver o caminho.${open ? ' Disponível, você é chamado primeiro para as lojas mais perto.' : ''} Depois da retirada, o cliente acompanha a sua posição até a entrega. Fora disso, ela não é enviada.`} />
      <Button label={state === 'denied' ? 'Abrir os ajustes do celular' : 'Ligar localização'} icon="target" kind="quiet" onPress={ask} />
    </View>
  );
}
