import { brand, Button, distance, distanceText, Empty, Screen, SpokenCode, Text, useTheme } from '@hunger/shared';
import { useRouter } from 'expo-router';
import { View } from 'react-native';

import { useCourier } from '@/courier';
import { onRoad, useDesk } from '@/desk';
import { openGoogleMaps, openWaze } from '@/ride-card';
import { StopsMap, useStops } from '@/ride-map';
import { SharingCard, useSharing } from '@/sharing';
import type { Stop } from '@/stops';
import type { Ride } from '@/types';

/** Paradas na ordem em que valem a pena: a primeira é para onde ir agora. */
export default function RouteScreen() {
  const theme = useTheme();
  const router = useRouter();
  const { desk } = useDesk();
  const { profile } = useCourier();
  const { me } = useSharing();
  const rides = onRoad(desk);
  const stops = useStops(rides);
  const of = (stop: Stop) => stop.rides.map((id) => rides.find((r) => r.id === id)).filter((r): r is Ride => !!r);
  const name = (stop: Stop) => (stop.kind === 'return' ? `Devolver na loja ${of(stop)[0]?.store.name}` : stop.kind === 'pickup' ? `Retirar na loja ${of(stop)[0]?.store.name}` : `Entregar para ${of(stop)[0]?.customer.name}`);
  if (!stops.length) {
    return (
      <Screen bottomInset={false}>
        <Text size={22} weight="bold" accessibilityRole="header">Rota</Text>
        <Empty icon="map" title="Nenhuma rota agora" text="Aceite uma corrida para ver o caminho." action="Ver corridas" onAction={() => router.push('/')} />
      </Screen>
    );
  }
  return (
    <Screen bottomInset={false}>
      <Text size={22} weight="bold" accessibilityRole="header">Rota</Text>
      <StopsMap stops={stops} label={(s, i) => `${i + 1}. ${name(s)}`} />
      <SharingCard delivering={rides.some((r) => r.status === 'delivering')} />
      {stops.map((stop, i) => {
        const [first] = of(stop);
        if (!first) return null;
        const place = stop.kind === 'dropoff' ? first.customer : first.store;
        const next = i === 0;
        return (
          <View key={`${stop.kind} ${stop.rides[0]}`} style={{ backgroundColor: theme.surface, borderWidth: 1, borderColor: next ? brand.yellow : theme.border, borderRadius: 18, padding: 15, gap: 14 }}>
            <View style={{ flexDirection: 'row', gap: 12 }}>
              <View style={{ width: 30, height: 30, borderRadius: 15, alignItems: 'center', justifyContent: 'center', backgroundColor: next ? brand.yellow : theme.muted }}><Text weight="bold" color={next ? brand.graphite : theme.text}>{i + 1}</Text></View>
              <View style={{ flex: 1 }}>
                <Text size={15.5} weight="semibold">{name(stop)}</Text>
                <Text size={13} soft>{of(stop).map((r) => `#${r.number}`).join(', ')}{next && me && stop.point ? ` · ${distanceText(distance(me, stop.point))} em linha reta` : ''}</Text>
                <Text size={13.5} color={theme.textSoft}>{[place.address, place.district].filter(Boolean).join(' – ')}</Text>
              </View>
            </View>
            {stop.kind === 'pickup' ? of(stop).map((r) => (r.pickup_code ? <SpokenCode key={r.id} title={`Código de retirada do #${r.number}`} code={r.pickup_code} hint="Fale este código na loja." /> : null)) : null}
            {next ? (
              <>
                <Button label="Iniciar caminho" icon="map" onPress={() => router.push('/navigate')} />
                <View style={{ flexDirection: 'row', gap: 11 }}>
                  <Button label="Google Maps" kind="quiet" onPress={() => openGoogleMaps(first, profile?.signup.vehicle)} style={{ flex: 1 }} />
                  <Button label="Waze" kind="quiet" onPress={() => openWaze(first)} style={{ flex: 1 }} />
                </View>
              </>
            ) : null}
          </View>
        );
      })}
    </Screen>
  );
}
