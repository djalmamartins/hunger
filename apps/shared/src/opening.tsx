import { setAudioModeAsync, useAudioPlayer, useAudioPlayerStatus } from 'expo-audio';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import LottieView from 'lottie-react-native';
import { useEffect, useRef, useState } from 'react';
import { AccessibilityInfo, Animated, StyleSheet } from 'react-native';

import animation from '../assets/opening.json';
import { brand } from './theme';

/** Espera pelo som antes de começar sem ele. */
const SOUND_WAIT = 1000;
/** Som que chega até este ponto da animação entra já no lugar certo, a tempo da voz. */
const LAST_ENTRY = 1100;
/** Se o aparelho não avisar que a animação acabou, a abertura sai mesmo assim. */
const GIVE_UP = 4000;

/**
 * Abertura: o hambúrguer leva uma mordida e vira o "u" da logo.
 * Fica por cima do aplicativo, que carrega por baixo. O primeiro quadro é igual ao splash.png.
 * Com "reduzir movimento" ligado não toca nada: some assim que o aplicativo está pronto.
 */
export function Opening({ ready }: { ready: boolean }) {
  const [reduced, setReduced] = useState<boolean | null>(null);
  const [played, setPlayed] = useState(false);
  const [gone, setGone] = useState(false);
  const opacity = useRef(new Animated.Value(1)).current;

  useEffect(() => {
    AccessibilityInfo.isReduceMotionEnabled().then(setReduced, () => setReduced(false));
  }, []);

  useEffect(() => {
    if (!ready || reduced === null || !(played || reduced)) return;
    if (reduced) SplashScreen.hideAsync().catch(() => {});
    const fade = Animated.timing(opacity, { toValue: 0, duration: reduced ? 0 : 200, useNativeDriver: true });
    fade.start(({ finished }) => finished && setGone(true));
    return () => fade.stop();
  }, [ready, reduced, played, opacity]);

  if (gone) return null;
  return (
    <Animated.View style={[StyleSheet.absoluteFill, styles.cover, { opacity }]} accessibilityLabel="Hunger">
      <StatusBar style="light" />
      {reduced === false ? <Bite onEnd={() => setPlayed(true)} /> : null}
    </Animated.View>
  );
}

function Bite({ onEnd }: { onEnd: () => void }) {
  const view = useRef<LottieView>(null);
  const startedAt = useRef<number | null>(null);
  const sounded = useRef(false);
  const [laidOut, setLaidOut] = useState(false);
  const [waited, setWaited] = useState(false);
  // Baixa antes de tocar: pela rede do Expo Go, o som podia chegar depois do início da animação.
  const player = useAudioPlayer(require('../assets/opening.mp3'), { downloadFirst: true });
  const { isLoaded } = useAudioPlayerStatus(player);

  useEffect(() => {
    // Respeita o modo silencioso do aparelho e não interrompe a música de quem está ouvindo.
    setAudioModeAsync({ playsInSilentMode: false, interruptionMode: 'mixWithOthers' }).catch(() => {});
    const wait = setTimeout(() => setWaited(true), SOUND_WAIT);
    const giveUp = setTimeout(onEnd, GIVE_UP);
    return () => {
      clearTimeout(wait);
      clearTimeout(giveUp);
    };
    // Só na montagem: os prazos contam desde que a abertura aparece.
  }, []);

  useEffect(() => {
    if (!laidOut || !(isLoaded || waited)) return;
    if (startedAt.current === null) {
      startedAt.current = Date.now();
      SplashScreen.hideAsync().catch(() => {});
      view.current?.play();
    }
    if (!isLoaded || sounded.current) return;
    sounded.current = true;
    const late = Date.now() - startedAt.current;
    if (late < 50) player.play();
    else if (late < LAST_ENTRY) player.seekTo(late / 1000).then(() => player.play()).catch(() => {});
  }, [laidOut, isLoaded, waited, player]);

  return (
    <LottieView
      ref={view}
      source={animation}
      loop={false}
      style={styles.animation}
      onLayout={() => setLaidOut(true)}
      onAnimationFinish={() => startedAt.current !== null && onEnd()}
      onAnimationFailure={onEnd}
    />
  );
}

const styles = StyleSheet.create({
  cover: { backgroundColor: brand.graphite, alignItems: 'center', justifyContent: 'center' },
  animation: { width: 360, height: 360 },
});
