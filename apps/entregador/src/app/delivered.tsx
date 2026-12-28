import { brand, Button, Icon, money, plural, Text, useTheme } from '@hunger/shared';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';
import { AccessibilityInfo, Animated, ScrollView, Vibration, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { useDesk } from '@/desk';
import { useStops } from '@/ride-map';

/** Tempo para ler antes de seguir sozinho. */
const SECONDS = 5;

/** Parabéns no fim de cada entrega. Depois segue para a próxima parada já aceita ou volta para a tela principal. */
export default function DeliveredScreen() {
  const theme = useTheme();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { ride: done, earning } = useLocalSearchParams<{ ride: string; earning?: string }>();
  const { desk, reload } = useDesk();
  // Sem internet a lista ainda traz a entrega que acabou de terminar.
  const rides = (desk?.mine ?? []).filter((r) => r.id !== done);
  const [next] = useStops(rides);
  const ride = rides.find((r) => r.id === next?.rides[0]);
  const [fresh, setFresh] = useState(false);
  const [left, setLeft] = useState(SECONDS);

  const shown = useRef(new Animated.Value(0)).current;
  useEffect(() => {
    Vibration.vibrate([0, 120, 120, 120]);
    AccessibilityInfo.announceForAccessibility('Parabéns! Você finalizou a entrega.');
    AccessibilityInfo.isReduceMotionEnabled().catch(() => false).then((reduced) => {
      if (reduced) shown.setValue(1);
      else Animated.spring(shown, { toValue: 1, friction: 5, tension: 90, useNativeDriver: true }).start();
    });
  }, [shown]);
  useEffect(() => {
    reload().finally(() => setFresh(true));
  }, [reload]);

  const target = ride?.id;
  const gone = useRef(false);
  const go = useCallback(() => {
    if (gone.current) return;
    gone.current = true;
    if (target) router.replace({ pathname: '/navigate', params: { ride: target } });
    else router.dismissTo('/');
  }, [target, router]);
  useEffect(() => {
    if (!fresh) return;
    const timer = setInterval(() => setLeft((n) => n - 1), 1000);
    return () => clearInterval(timer);
  }, [fresh]);
  useEffect(() => {
    if (left <= 0) go();
  }, [left, go]);

  const today = desk?.earnings.today ?? 0;
  const pickup = next?.kind === 'pickup';
  return (
    <View style={{ flex: 1, backgroundColor: theme.background, paddingTop: insets.top, paddingBottom: insets.bottom + 16 }}>
      <ScrollView contentContainerStyle={{ flexGrow: 1, alignItems: 'center', justifyContent: 'center', gap: 12, padding: 24 }}>
        <Animated.View style={{ width: 124, height: 124, borderRadius: 62, marginBottom: 12, backgroundColor: brand.yellow, alignItems: 'center', justifyContent: 'center', opacity: shown.interpolate({ inputRange: [0, 0.4], outputRange: [0, 1], extrapolate: 'clamp' }), transform: [{ scale: shown.interpolate({ inputRange: [0, 1], outputRange: [0.4, 1] }) }] }}>
          <Icon name="thumb" size={66} color={brand.graphite} />
        </Animated.View>
        <Text size={27} weight="bold" center accessibilityRole="header">Parabéns!</Text>
        <Text size={17} center>Você finalizou a entrega.</Text>
        {earning ? <Text size={17} weight="semibold" color={brand.yellow}>Você ganhou {money(Number(earning))}</Text> : null}
        {fresh && today ? <Text soft center>{plural(today, 'entrega', 'entregas')} hoje</Text> : null}
        {fresh && ride ? (
          <View style={{ alignSelf: 'stretch', flexDirection: 'row', alignItems: 'center', gap: 14, marginTop: 18, padding: 15, borderRadius: 18, borderWidth: 1, borderColor: theme.border, backgroundColor: theme.surface }}>
            <Icon name={pickup ? 'store' : 'home'} size={26} color={brand.yellow} />
            <View style={{ flex: 1 }}>
              <Text size={12.5} soft>{pickup ? 'Próxima parada: retirar na loja' : 'Próxima entrega'}</Text>
              <Text size={16} weight="semibold">{pickup ? ride.store.name : ride.customer.name}</Text>
              <Text size={13} soft>{(pickup ? [ride.store.address, ride.store.district] : [ride.customer.address, ride.customer.district]).filter(Boolean).join(' – ')}</Text>
            </View>
          </View>
        ) : null}
      </ScrollView>
      <View style={{ paddingHorizontal: 22, gap: 10 }}>
        <Button label={ride ? 'Ir para a próxima' : 'Voltar para o início'} busy={!fresh} onPress={go} />
        {fresh ? <Text size={12.5} soft center>{ride ? 'O caminho abre' : 'A tela principal abre'} em {Math.max(0, left)} s</Text> : null}
      </View>
    </View>
  );
}
