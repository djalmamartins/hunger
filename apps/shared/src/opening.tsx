import { setAudioModeAsync, useAudioPlayer, useAudioPlayerStatus } from 'expo-audio';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import LottieView from 'lottie-react-native';
import { useEffect, useRef, useState } from 'react';
import { AccessibilityInfo, Animated, StyleSheet } from 'react-native';

import animation from '../assets/opening.json';
import { brand } from './theme';

/** Espera pelo som antes de começar sem ele. */
const SOUND_WAIT = 400;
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
  const started = useRef(false);
  const [laidOut, setLaidOut] = useState(false);
  const [waited, setWaited] = useState(false);
  const player = useAudioPlayer(require('../assets/opening.mp3'));
  const { isLoaded } = useAudioPlayerStatus(player);

  useEffect(() => {
    // Respeita o modo silencioso do iPhone e não interrompe a música de quem está ouvindo.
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
    if (!laidOut || started.current || !(isLoaded || waited)) return;
    started.current = true;
    SplashScreen.hideAsync().catch(() => {});
    view.current?.play();
    if (isLoaded) player.play();
  }, [laidOut, isLoaded, waited, player]);

  return (
    <LottieView
      ref={view}
      source={animation}
      loop={false}
      style={styles.animation}
      onLayout={() => setLaidOut(true)}
      onAnimationFinish={() => started.current && onEnd()}
      onAnimationFailure={onEnd}
    />
  );
}

const styles = StyleSheet.create({
  cover: { backgroundColor: brand.graphite, alignItems: 'center', justifyContent: 'center' },
  animation: { width: 360, height: 360 },
});
