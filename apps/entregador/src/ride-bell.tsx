import { brand, Icon, Text } from '@hunger/shared';
import { setAudioModeAsync, useAudioPlayer } from 'expo-audio';
import { activateKeepAwakeAsync, deactivateKeepAwake } from 'expo-keep-awake';
import { useRouter } from 'expo-router';
import { useEffect } from 'react';
import { AccessibilityInfo, AppState, Pressable, Vibration, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { useDesk } from './desk';

const AGAIN = 5000;
/** Depois disso o sino para sozinho; a corrida continua na lista. */
const LIMIT = 60_000;

/** Sino de corrida nova, em qualquer aba. Repete até o entregador aceitar, recusar ou tocar no aviso, ou a corrida sair da lista. */
export function RideBell() {
  const { desk, ringing, hush } = useDesk();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  // Carregado antes de precisar, para o primeiro toque não atrasar.
  const player = useAudioPlayer(require('../assets/sounds/ride.wav'), { downloadFirst: true });
  const online = !!desk?.online;
  const calls = ringing.join();

  useEffect(() => {
    if (!online) return;
    // Com a tela apagada o celular congela o aplicativo e o sino não toca: enquanto disponível, ela fica acesa.
    activateKeepAwakeAsync('online').catch(() => {});
    return () => {
      deactivateKeepAwake('online').catch(() => {});
    };
  }, [online]);

  useEffect(() => {
    if (!calls) return;
    const ring = () => {
      if (AppState.currentState !== 'active') return;
      Vibration.vibrate([0, 500, 200, 500]);
      // Aviso de trabalho: toca mesmo no silencioso e abaixa a música ou o GPS por um instante. A abertura usa outro modo, por isso é definido aqui.
      setAudioModeAsync({ playsInSilentMode: true, interruptionMode: 'duckOthers' }).then(() => player.seekTo(0)).then(() => player.play()).catch(() => {});
    };
    AccessibilityInfo.announceForAccessibility('Corrida nova');
    ring();
    const again = setInterval(ring, AGAIN);
    const limit = setTimeout(hush, LIMIT);
    return () => {
      clearInterval(again);
      clearTimeout(limit);
      Vibration.cancel();
      player.pause();
    };
  }, [calls, player, hush]);

  if (!ringing.length) return null;
  const open = () => {
    hush();
    router.navigate('/');
  };
  return (
    <View pointerEvents="box-none" style={{ position: 'absolute', left: 12, right: 12, top: insets.top + 8, alignItems: 'center' }}>
      <Pressable accessibilityRole="button" accessibilityLabel="Corrida nova. Parar o sino e ver" onPress={open} style={{ width: '100%', maxWidth: 616, flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, borderRadius: 18, backgroundColor: brand.yellow }}>
        <Icon name="bell" size={26} color={brand.graphite} />
        <View style={{ flex: 1 }}>
          <Text size={16} weight="bold" color={brand.graphite}>{ringing.length > 1 ? `${ringing.length} corridas novas!` : 'Corrida nova!'}</Text>
          <Text size={13} color={brand.graphite}>Toque para parar o sino e ver</Text>
        </View>
      </Pressable>
    </View>
  );
}
