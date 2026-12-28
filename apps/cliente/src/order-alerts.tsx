import { api, brand, findPlace, Icon, readJson, Text, useSession, useTheme, writeJson, type IconName } from '@hunger/shared';
import { setAudioModeAsync, useAudioPlayer } from 'expo-audio';
import { usePathname, useRouter } from 'expo-router';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { AccessibilityInfo, Animated, AppState, Pressable, StyleSheet, Vibration, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { alertFor, arrivalAlert, arrivalKey, compare, nearAlert, type Alert, type Known } from './order-alerts-rules';
import { isOpen } from './parts';
import { addressText } from './tracker';
import type { Order } from './types';

const STORED = 'hunger.orders.seen';
/** Pedidos em que já avisamos que o entregador está perto. */
const NEAR = 'hunger.orders.near';
/** Chegadas já avisadas. */
const ARRIVED = 'hunger.orders.arrived';
/** Com pedido em andamento, confere no mesmo ritmo da tela de acompanhamento; sem pedido, só de vez em quando. */
const ACTIVE = 8000;
const IDLE = 60_000;
/** Espera a abertura terminar para o primeiro aviso não tocar por baixo dela. */
const FIRST = 2500;
const SHOWN: Record<Alert['kind'], number> = { thumb: 2600, step: 5000, review: 12_000, cancelled: 9000, arrived: 12_000 };
const BUZZ: Record<Alert['kind'], number[]> = { thumb: [0, 120], step: [0, 200], review: [0, 120, 120, 120], cancelled: [0, 500], arrived: [0, 400, 200, 400, 200, 400] };

type Value = {
  /** Pedido lido por uma tela: avisa se ele andou. */
  follow: (order: Order) => void;
  /** Mudança feita pela própria pessoa: `announce` mostra o aviso, sem ele só anota. */
  record: (order: Order, announce?: boolean) => void;
};
const Context = createContext<Value | null>(null);

/** Segue os pedidos em qualquer tela e avisa cada etapa uma vez só, com som, vibração e um cartão que some sozinho. */
export function OrderAlerts({ children }: { children: ReactNode }) {
  const { account } = useSession();
  const [queue, setQueue] = useState<Alert[]>([]);
  const known = useRef<Known | null>(null);
  const near = useRef<string[]>([]);
  const arrived = useRef<string[]>([]);
  const [loaded, setLoaded] = useState(false);
  const signedIn = account !== null;
  /** Refaz a conferência agora, quando um pedido acaba de mudar por aqui. */
  const wake = useRef<(() => void) | null>(null);

  useEffect(() => {
    Promise.all([readJson<Known>(STORED), readJson<string[]>(NEAR), readJson<string[]>(ARRIVED)]).then(([saved, warned, came]) => {
      arrived.current = [...arrived.current, ...(came ?? [])];
      near.current = [...near.current, ...(warned ?? [])];
      // Um pedido pode ter sido feito antes de a leitura terminar.
      known.current = { ...saved, ...known.current };
      setLoaded(true);
    });
  }, []);

  const save = useCallback((next: Known) => {
    known.current = next;
    writeJson(STORED, next);
  }, []);

  const checkNear = useCallback(async (order: Order) => {
    if (order.arrival || !order.tracking?.courier || near.current.includes(order.id)) return;
    const text = addressText(order);
    const home = order.tracking.destination ?? (text ? await findPlace(text) : null);
    const alert = home && nearAlert(order, order.tracking, home);
    // A tela do pedido e a conferência geral leem em paralelo: quem chega depois da busca confere de novo.
    if (!alert || near.current.includes(order.id)) return;
    near.current = [order.id, ...near.current].slice(0, 20);
    writeJson(NEAR, near.current);
    setQueue((q) => [...q, alert]);
  }, []);

  const checkArrival = useCallback((order: Order) => {
    const alert = arrivalAlert(order);
    const key = arrivalKey(order);
    if (!alert || arrived.current.includes(key)) return;
    arrived.current = [key, ...arrived.current].slice(0, 20);
    writeJson(ARRIVED, arrived.current);
    // "Está perto" ou "a caminho" ainda na fila já não valem.
    setQueue((q) => [...q.filter((a, i) => i === 0 || a.order !== alert.order), alert]);
  }, []);

  const receive = useCallback((orders: Order[], whole: boolean) => {
    if (!known.current) return;
    const { known: next, alerts } = compare(known.current, orders);
    // A lista completa também serve para esquecer pedidos que já saíram dela.
    save(whole ? Object.fromEntries(orders.map((o) => [o.id, next[o.id]])) : next);
    // Etapa nova do mesmo pedido substitui a que ainda esperava na fila; a que está na tela termina.
    if (alerts.length) setQueue((q) => [...q.filter((a, i) => i === 0 || !alerts.some((n) => n.order === a.order)), ...alerts]);
    orders.forEach(checkArrival);
    orders.forEach(checkNear);
  }, [save, checkArrival, checkNear]);

  const follow = useCallback((order: Order) => receive([order], false), [receive]);
  const record = useCallback((order: Order, announce = false) => {
    save({ ...known.current, [order.id]: order.status });
    if (announce) setQueue((q) => [...q, alertFor(order)]);
  }, [save]);

  useEffect(() => {
    if (!signedIn || !loaded) return;
    let stopped = false;
    let timer: ReturnType<typeof setTimeout>;
    let turn = 0;
    const check = async () => {
      clearTimeout(timer);
      const mine = ++turn;
      let wait = ACTIVE;
      if (AppState.currentState === 'active') {
        try {
          const orders = await api<Order[]>('/orders');
          if (stopped || mine !== turn) return;
          receive(orders, true);
          wait = orders.some(isOpen) ? ACTIVE : IDLE;
        } catch {
          // Sem internet: tenta de novo na próxima volta.
        }
      }
      if (!stopped && mine === turn) timer = setTimeout(check, wait);
    };
    timer = setTimeout(check, FIRST);
    const listener = AppState.addEventListener('change', (state) => state === 'active' && check());
    wake.current = check;
    return () => {
      stopped = true;
      clearTimeout(timer);
      listener.remove();
      wake.current = null;
      setQueue([]);
    };
  }, [signedIn, loaded, receive]);

  const recordAndWatch = useCallback((order: Order, announce?: boolean) => {
    record(order, announce);
    wake.current?.();
  }, [record]);

  const value = useMemo(() => ({ follow, record: recordAndWatch }), [follow, recordAndWatch]);
  const done = useCallback(() => setQueue((q) => q.slice(1)), []);
  const alert = queue[0];
  return (
    <Context.Provider value={value}>
      {children}
      <Sounds alert={alert} />
      {alert ? alert.kind === 'thumb' ? <Thumb key={`${alert.order}.${alert.title}`} alert={alert} onDone={done} /> : <Banner key={`${alert.order}.${alert.title}`} alert={alert} onDone={done} /> : null}
    </Context.Provider>
  );
}

export function useOrderAlerts(): Value {
  const value = useContext(Context);
  if (!value) throw new Error('OrderAlerts ausente');
  return value;
}

function Sounds({ alert }: { alert?: Alert }) {
  const thumb = useAudioPlayer(require('../assets/sounds/accepted.wav'));
  const step = useAudioPlayer(require('../assets/sounds/step.wav'));
  const review = useAudioPlayer(require('../assets/sounds/review.wav'));
  const cancelled = useAudioPlayer(require('../assets/sounds/cancelled.wav'));

  useEffect(() => {
    // Respeita o modo silencioso do iPhone e não interrompe a música de quem está ouvindo.
    setAudioModeAsync({ playsInSilentMode: false, interruptionMode: 'mixWithOthers' }).catch(() => {});
  }, []);

  useEffect(() => {
    if (!alert) return;
    Vibration.vibrate(BUZZ[alert.kind]);
    AccessibilityInfo.announceForAccessibility(`${alert.title} ${alert.text}`);
    const player = { thumb, step, review, cancelled, arrived: step }[alert.kind];
    // Som é um extra: se o aparelho não puder tocar, o aviso continua na tela.
    player.seekTo(0).then(() => player.play()).catch(() => {});
  }, [alert, thumb, step, review, cancelled]);
  return null;
}

/** Entra, espera e sai sozinho. Com "reduzir movimento", só aparece e some. */
function useShow(kind: Alert['kind'], onDone: () => void) {
  const shown = useRef(new Animated.Value(0)).current;
  const [still, setStill] = useState(false);
  const leave = useCallback(() => Animated.timing(shown, { toValue: 0, duration: 180, useNativeDriver: true }).start(() => onDone()), [shown, onDone]);
  useEffect(() => {
    let timer: ReturnType<typeof setTimeout>;
    let gone = false;
    AccessibilityInfo.isReduceMotionEnabled().catch(() => false).then((reduced) => {
      if (gone) return;
      setStill(reduced);
      if (reduced) shown.setValue(1);
      else Animated.spring(shown, { toValue: 1, friction: 5, tension: 90, useNativeDriver: true }).start();
      timer = setTimeout(leave, SHOWN[kind]);
    });
    return () => {
      gone = true;
      clearTimeout(timer);
    };
  }, [kind, leave, shown]);
  return { shown, still, leave };
}

function Thumb({ alert, onDone }: { alert: Alert; onDone: () => void }) {
  const theme = useTheme();
  const { shown, still } = useShow(alert.kind, onDone);
  const opacity = shown.interpolate({ inputRange: [0, 0.4], outputRange: [0, 1], extrapolate: 'clamp' });
  const scale = shown.interpolate({ inputRange: [0, 1], outputRange: [0.4, 1] });
  const rotate = shown.interpolate({ inputRange: [0, 1], outputRange: ['-35deg', '0deg'] });
  return (
    // Não segura o toque: a pessoa continua usando a tela por baixo.
    <View pointerEvents="none" style={[StyleSheet.absoluteFill, styles.center]}>
      <Animated.View style={[styles.card, styles.shadow, { backgroundColor: theme.surface, opacity }]}>
        <Animated.View style={[styles.circle, { transform: still ? [] : [{ scale }, { rotate }] }]}>
          <Icon name="thumb" size={58} color={brand.graphite} />
        </Animated.View>
        <Text size={19} weight="bold" center>{alert.title}</Text>
        <Text size={13.5} soft center>{alert.text}</Text>
      </Animated.View>
    </View>
  );
}

const ICONS: Partial<Record<Alert['status'], IconName>> = { preparing: 'cutlery', ready: 'bag', delivering: 'moto', completed: 'star', cancelled: 'close' };

function Banner({ alert, onDone }: { alert: Alert; onDone: () => void }) {
  const router = useRouter();
  const path = usePathname();
  const insets = useSafeAreaInsets();
  const { shown, still, leave } = useShow(alert.kind, onDone);
  const translateY = shown.interpolate({ inputRange: [0, 1], outputRange: [-140, 0] });
  const review = alert.kind === 'review';
  const open = () => {
    leave();
    if (path !== `/order/${alert.order}`) router.push({ pathname: '/order/[id]', params: { id: alert.order } });
  };
  return (
    <Animated.View pointerEvents="box-none" style={[styles.top, { top: insets.top + 8, opacity: shown, transform: still ? [] : [{ translateY }] }]}>
      <Pressable accessibilityRole="button" accessibilityLabel={`${alert.title} ${alert.text}${review ? ' Avaliar' : ''}`} onPress={open} style={[styles.banner, styles.shadow]}>
        <View style={[styles.small, alert.kind === 'cancelled' ? { backgroundColor: '#4A4B52' } : null]}>
          <Icon name={ICONS[alert.status] ?? 'bell'} size={22} color={alert.kind === 'cancelled' ? brand.white : brand.graphite} />
        </View>
        <View style={{ flex: 1 }}>
          <Text size={15} weight="semibold" color={brand.white}>{alert.title}</Text>
          <Text size={13} color="#C9CAD0" numberOfLines={2}>{alert.text}</Text>
        </View>
        {review ? <View style={styles.action}><Text size={13} weight="semibold" color={brand.graphite}>Avaliar</Text></View> : null}
      </Pressable>
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  center: { alignItems: 'center', justifyContent: 'center', padding: 32 },
  card: { width: '100%', maxWidth: 300, borderRadius: 26, padding: 24, gap: 8, alignItems: 'center' },
  circle: { width: 108, height: 108, borderRadius: 54, marginBottom: 8, backgroundColor: brand.yellow, alignItems: 'center', justifyContent: 'center' },
  shadow: { shadowColor: '#000', shadowOpacity: 0.25, shadowRadius: 20, shadowOffset: { width: 0, height: 8 }, elevation: 10 },
  top: { position: 'absolute', left: 12, right: 12, alignItems: 'center' },
  banner: { width: '100%', maxWidth: 616, flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, borderRadius: 18, backgroundColor: brand.graphite },
  small: { width: 42, height: 42, borderRadius: 21, backgroundColor: brand.yellow, alignItems: 'center', justifyContent: 'center' },
  action: { paddingHorizontal: 14, minHeight: 36, justifyContent: 'center', borderRadius: 11, backgroundColor: brand.yellow },
});
