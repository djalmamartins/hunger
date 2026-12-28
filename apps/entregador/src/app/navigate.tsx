import { api, brand, Button, distance, Empty, GuideMap, Icon, IconButton, Notice, readJson, Screen, SpokenCode, Text, useAction, useTheme, writeJson } from '@hunger/shared';
import { setAudioModeAsync } from 'expo-audio';
import { useKeepAwake } from 'expo-keep-awake';
import { useLocalSearchParams, useRouter } from 'expo-router';
import * as Speech from 'expo-speech';
import { useEffect, useRef, useState } from 'react';
import { Linking, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { useCourier } from '@/courier';
import { onRoad, useDesk } from '@/desk';
import { minutesText, speech, stepText } from '@/guide';
import { AtDoor, callCustomer, DeliveryActions } from '@/issue';
import { delivered, openGoogleMaps, openWaze } from '@/ride-card';
import { useStops } from '@/ride-map';
import { SharingCard, useSharing } from '@/sharing';
import { holdStop, type Stop } from '@/stops';
import { useDirections } from '@/use-directions';

const MUTED = 'hunger.guide.muted';

/** Caminho pelas ruas até a parada, com voz. Retirou ou entregou, segue sozinho para a próxima. */
export default function NavigateScreen() {
  useKeepAwake();
  const theme = useTheme();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const asked = useLocalSearchParams<{ ride?: string }>().ride;
  const { desk, reload } = useDesk();
  const { busy, error, run } = useAction();
  const { profile } = useCourier();
  const { state, me } = useSharing();
  const rides = onRoad(desk);
  const stops = useStops(rides);
  const held = useRef<Stop | null>(null);
  const stop = holdStop(stops, held.current, asked);
  useEffect(() => {
    held.current = stop;
  });
  const key = stop ? `${stop.kind} ${stop.rides[0]}` : null;
  const { track, progress, failed, off } = useDirections(key, stop?.point ?? null, me);
  const [muted, setMuted] = useState(false);

  useEffect(() => {
    readJson<boolean>(MUTED).then((m) => m && setMuted(true));
    return () => void Speech.stop();
  }, []);
  const mute = () => {
    if (!muted) Speech.stop();
    setMuted(!muted);
    writeJson(MUTED, !muted);
  };

  const said = useRef(new Set<string>());
  useEffect(() => {
    said.current = new Set();
  }, [track]);
  useEffect(() => {
    const text = track && progress && !off ? speech(track, progress, said.current) : null;
    if (!text || muted) return;
    // Mesmo modo do sino: abaixa a música por um instante.
    setAudioModeAsync({ playsInSilentMode: true, interruptionMode: 'duckOthers' }).catch(() => {}).then(() => {
      Speech.stop();
      Speech.speak(text, { language: 'pt-BR' });
    });
  }, [track, progress?.done, off, muted]);

  const ride = rides.find((r) => r.id === stop?.rides[0]);
  if (!stop || !ride) {
    return (
      <Screen>
        <Empty icon="check" title="Nenhuma parada agora" text="Quando você aceitar uma corrida, o caminho aparece aqui." action="Voltar" onAction={() => router.back()} />
      </Screen>
    );
  }
  const pickup = stop.kind === 'pickup';
  const back = stop.kind === 'return';
  const place = pickup || back ? ride.store : ride.customer;
  const away = me && stop.point ? distance(me, stop.point) : null;
  const here = away !== null && away < 50;
  // Fora do caminho, a instrução antiga levaria para o lugar errado.
  const step = track && progress && !off ? track.steps[progress.step] : null;
  const waiting = state !== 'on' ? null : !stop.point ? 'Não achei este endereço no mapa.' : !me ? 'Procurando a sua posição…' : failed ? 'Não consegui traçar o caminho agora. Vou tentar de novo.' : off ? 'Você saiu do caminho. Traçando outro…' : 'Traçando o caminho…';
  // Longe da loja, o espaço é do mapa.
  const codes = pickup && (away === null || away < 300) ? rides.filter((r) => stop.rides.includes(r.id) && r.pickup_code) : [];
  return (
    <View style={{ flex: 1, backgroundColor: theme.background }}>
      <View style={{ paddingTop: insets.top + 10, paddingBottom: 14, paddingHorizontal: 14, flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: brand.yellow }}>
        <Icon name={here ? 'pin' : step?.icon ?? 'map'} size={38} color={brand.graphite} />
        <View style={{ flex: 1 }} accessibilityLiveRegion="polite">
          {step && progress && !here ? <Text size={22} weight="bold" color={brand.graphite}>{stepText(progress.toStep)}</Text> : null}
          <Text size={16} weight="semibold" color={brand.graphite} numberOfLines={3}>{here ? 'Você chegou' : step?.text ?? waiting ?? 'Ligue a localização para ver o caminho.'}</Text>
        </View>
        <IconButton name={muted ? 'volumeOff' : 'volume'} label={muted ? 'Ligar a voz' : 'Desligar a voz'} background={brand.graphite} color={brand.yellow} onPress={mute} />
        <IconButton name="close" label="Fechar o caminho" background={brand.graphite} color={brand.yellow} onPress={() => router.back()} />
      </View>
      <GuideMap line={track?.points ?? []} to={stop.point} icon={pickup || back ? 'store' : 'home'} label={place.name} me={me} bearing={progress && progress.off < 40 ? progress.bearing : null} showMe={state === 'on'} />
      <View style={{ padding: 15, paddingBottom: insets.bottom + 12, gap: 12, backgroundColor: theme.surface }}>
        {state === 'on' ? null : <SharingCard delivering={!pickup && !back} />}
        <View style={{ flexDirection: 'row', gap: 12, alignItems: 'center' }}>
          <View style={{ flex: 1 }}>
            <Text size={12.5} soft>{back ? 'Devolver na loja' : pickup ? 'Retirar na loja' : 'Entregar para'} · {rides.filter((r) => stop.rides.includes(r.id)).map((r) => `#${r.number}`).join(', ')}</Text>
            <Text size={16.5} weight="semibold" numberOfLines={1}>{place.name}</Text>
            <Text size={13.5} color={theme.textSoft} numberOfLines={2}>{[place.address, place.district].filter(Boolean).join(' – ')}</Text>
          </View>
          {progress && !off && !here ? (
            <View style={{ alignItems: 'flex-end' }}>
              <Text size={20} weight="bold">{minutesText(progress.seconds)}</Text>
              <Text size={13} soft>{stepText(progress.left)}</Text>
            </View>
          ) : null}
          {place.phone ? <IconButton name="phone" label={`Ligar para ${place.name}`} background={theme.muted} color={theme.text} onPress={() => (pickup || back ? Linking.openURL(`tel:${place.phone}`) : run(async () => {
            await callCustomer(ride);
            await reload();
          }))} /> : null}
        </View>
        {codes.map((r) => <SpokenCode key={r.id} title={`Código de retirada do #${r.number}`} code={r.pickup_code ?? ''} hint="Fale este código na loja." />)}
        {pickup ? rides.filter((r) => r.team && stop.rides.includes(r.id)).map((r) => <Button key={r.id} label={`Saí para entregar o #${r.number}`} busy={busy} onPress={() => run(async () => {
          await api(`/courier/rides/${r.id}/advance`, {});
          await reload();
        })} />) : null}
        <Notice kind="error" text={error} />
        {ride.at_door && !pickup && !back ? <AtDoor /> : null}
        {back ? <Text size={13.5} soft>Entregue o pedido no balcão. Quando a loja confirmar no painel, esta parada some.</Text> : pickup ? null : <DeliveryActions key={ride.id} ride={ride} onDone={() => router.replace(delivered(ride))} />}
        {(failed || !stop.point) && !here ? (
          <>
            <Notice kind="info" text="Enquanto isso, você pode abrir em outro aplicativo." />
            <View style={{ flexDirection: 'row', gap: 11 }}>
              <Button label="Google Maps" kind="quiet" onPress={() => openGoogleMaps(ride, profile?.signup.vehicle)} style={{ flex: 1 }} />
              <Button label="Waze" kind="quiet" onPress={() => openWaze(ride)} style={{ flex: 1 }} />
            </View>
          </>
        ) : null}
        {/* Exigência da licença do mapa de ruas. */}
        {track ? <Text size={11} soft>Caminho sem o trânsito do momento · © OpenStreetMap</Text> : null}
      </View>
    </View>
  );
}
