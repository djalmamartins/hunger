import { Button, Empty, Screen, SpokenCode, Text, useTheme } from '@hunger/shared';
import { useRouter } from 'expo-router';
import { View } from 'react-native';

import { useCourier } from '@/courier';
import { useDesk } from '@/desk';
import { openGoogleMaps, openWaze, Route } from '@/ride-card';
import { RideMap } from '@/ride-map';
import { SharingCard } from '@/sharing';

export default function RouteScreen() {
  const theme = useTheme();
  const router = useRouter();
  const { desk } = useDesk();
  const { profile } = useCourier();
  const rides = desk?.mine ?? [];
  return (
    <Screen bottomInset={false}>
      <Text size={22} weight="bold" accessibilityRole="header">Rota</Text>
      {rides.map((r) => (
        <View key={r.id} style={{ backgroundColor: theme.surface, borderWidth: 1, borderColor: theme.border, borderRadius: 18, padding: 15, gap: 14 }}>
          <Text size={16.5} weight="semibold">#{r.number} · {r.status === 'ready' ? 'Ir até a loja' : 'Ir até o cliente'}</Text>
          <RideMap ride={r} />
          {r.pickup_code ? <SpokenCode title="Código de retirada" code={r.pickup_code} hint="Fale este código na loja." /> : null}
          <SharingCard delivering={r.status === 'delivering'} />
          <Route ride={r} />
          <View style={{ flexDirection: 'row', gap: 11 }}>
            <Button label="Google Maps" onPress={() => openGoogleMaps(r, profile?.signup.vehicle)} style={{ flex: 1 }} />
            <Button label="Waze" kind="quiet" onPress={() => openWaze(r)} style={{ flex: 1 }} />
          </View>
        </View>
      ))}
      {!rides.length ? <Empty icon="map" title="Nenhuma rota agora" text="Aceite uma corrida para ver o caminho." action="Ver corridas" onAction={() => router.push('/')} /> : null}
    </Screen>
  );
}
