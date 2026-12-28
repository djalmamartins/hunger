import { api, brand, Button, distance, distanceText, errorText, Icon, money, Notice, Photo, plural, SpokenCode, Text, useTheme } from '@hunger/shared';
import { useRouter } from 'expo-router';
import { useEffect, useState } from 'react';
import { Linking, View } from 'react-native';

import { DeliverSheet } from './deliver-sheet';
import { useDesk } from './desk';
import { SharingCard, useSharing } from './sharing';
import type { Ride } from './types';

/** Tela de parabéns; ela mesma atualiza as corridas e decide para onde ir. */
export const delivered = (ride: Ride) => ({ pathname: '/delivered' as const, params: { ride: ride.id, ...(ride.earning === null ? {} : { earning: String(ride.earning) }) } });

/** Endereço do próximo ponto: a loja antes da retirada, o cliente depois. */
export function destination(ride: Ride): string {
  const place = ride.status === 'ready' ? [ride.store.address, ride.store.district] : [ride.customer.address, ride.customer.district];
  return [...place, ride.store.city, ride.store.state].filter(Boolean).join(', ');
}

/** Ponto que o cliente marcou no mapa, quando a corrida já está indo para ele. */
const marked = (ride: Ride): string | null => (ride.status === 'delivering' && ride.customer.point ? `${ride.customer.point.lat},${ride.customer.point.lng}` : null);

/** De bicicleta, o modo fica por conta do Google Maps: nem toda cidade tem rota de bicicleta. */
export const openGoogleMaps = (ride: Ride, vehicle?: string) => Linking.openURL(`https://www.google.com/maps/dir/?api=1${vehicle === 'bicicleta' ? '' : '&travelmode=driving'}&destination=${encodeURIComponent(marked(ride) ?? destination(ride))}`);
export const openWaze = (ride: Ride) => Linking.openURL(`https://waze.com/ul?navigate=yes&${marked(ride) ? `ll=${marked(ride)}` : `q=${encodeURIComponent(destination(ride))}`}`);

export function Route({ ride }: { ride: Ride }) {
  const theme = useTheme();
  const point = (title: string, name: string, lines: (string | null)[], end?: boolean) => (
    <View style={{ flexDirection: 'row', gap: 13 }}>
      <View style={{ alignItems: 'center', width: 16 }}>
        <View style={{ width: 14, height: 14, borderRadius: 7, marginTop: 3, backgroundColor: end ? 'transparent' : brand.yellow, borderWidth: end ? 4 : 0, borderColor: brand.yellow }} />
        {end ? null : <View style={{ flex: 1, width: 2, marginVertical: 4, backgroundColor: '#55565F' }} />}
      </View>
      <View style={{ flex: 1, paddingBottom: end ? 0 : 14 }}>
        <Text size={12.5} soft>{title}</Text>
        <Text size={15} weight="semibold">{name}</Text>
        {lines.filter(Boolean).map((l) => <Text key={l} size={13.5} color={theme.textSoft}>{l}</Text>)}
      </View>
    </View>
  );
  const city = `${ride.store.city}/${ride.store.state}`;
  return (
    <View>
      {point('Retirar na loja', ride.store.name, [ride.store.address, [ride.store.district, city].filter(Boolean).join(' – ')])}
      {point('Entregar para', ride.customer.name, [ride.customer.address, [ride.customer.district, city].filter(Boolean).join(' – ')], true)}
    </View>
  );
}

export function RideCard({ ride, onMoved }: { ride: Ride; onMoved?: (status: string) => void }) {
  const theme = useTheme();
  const { reload, hush } = useDesk();
  const router = useRouter();
  const { me } = useSharing();
  const [busy, setBusy] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [delivering, setDelivering] = useState(false);
  const isNew = ride.charge === null && ride.status === 'ready';

  const act = async (action: 'accept' | 'refuse' | 'advance') => {
    // Já está respondendo: o sino não precisa continuar.
    hush();
    setBusy(action);
    setError(null);
    try {
      const result = await api<{ status: string }>(`/courier/rides/${ride.id}/${action}`, {});
      await reload();
      onMoved?.(result.status);
    } catch (e) {
      setError(errorText(e));
      reload();
    } finally {
      setBusy(null);
    }
  };

  return (
    <View style={{ backgroundColor: theme.surface, borderWidth: 1, borderColor: theme.border, borderRadius: 18, padding: 15, gap: 14 }}>
      <View style={{ flexDirection: 'row', gap: 13 }}>
        <Photo url={ride.store.logo} size={64} />
        <View style={{ flex: 1 }}>
          <Text size={16.5} weight="semibold" numberOfLines={1}>{ride.store.name}</Text>
          {isNew && me && ride.store.point ? <Text size={13} weight="medium">A {distanceText(distance(me, ride.store.point))} de você</Text> : null}
          <Text size={13} soft>#{ride.number} · {plural(ride.items.reduce((n, i) => n + i.quantity, 0), 'item', 'itens')}</Text>
          <Text size={13} soft numberOfLines={2}>{ride.items.map((i) => (i.quantity > 1 ? `${i.quantity}x ${i.name}` : i.name)).join(' + ')}</Text>
        </View>
        <View style={{ alignItems: 'flex-end' }}>
          {ride.earning === null ? <Icon name="store" size={20} color={brand.yellow} /> : <Text size={11.5} soft>Você ganha</Text>}
          {ride.earning === null ? <Text size={12.5} weight="semibold">Da sua loja</Text> : <Text size={17} weight="bold">{money(ride.earning)}</Text>}
        </View>
      </View>
      {ride.pickup_code ? <SpokenCode title="Código de retirada" code={ride.pickup_code} hint="Fale este código na loja. Quando ela liberar o pedido, a tela muda sozinha." /> : null}
      <Route ride={ride} />
      {ride.status === 'delivering' ? <SharingCard delivering /> : null}
      {ride.charge ? (
        <View style={{ flexDirection: 'row', gap: 10, alignItems: 'center', backgroundColor: theme.muted, borderRadius: 12, padding: 12 }}>
          <Icon name="wallet" size={20} color={brand.yellow} />
          <Text size={13.5} weight="medium" style={{ flex: 1 }}>Receber {money(ride.charge.total)} · {ride.charge.payment}{ride.charge.change_for ? ` · levar troco para ${money(ride.charge.change_for)}` : ''}</Text>
        </View>
      ) : null}
      {ride.notes ? <Text size={13.5} soft>Observação: {ride.notes}</Text> : null}
      <Notice kind="error" text={error} />
      {isNew && ride.offer_seconds !== null ? <Turn key={ride.id} seconds={ride.offer_seconds} /> : null}
      {isNew ? (
        <View style={{ flexDirection: 'row', gap: 11 }}>
          <Button label="Recusar" kind="quiet" busy={busy === 'refuse'} disabled={!!busy && busy !== 'refuse'} onPress={() => act('refuse')} style={{ flex: 1 }} />
          <Button label="Aceitar" busy={busy === 'accept'} disabled={!!busy && busy !== 'accept'} onPress={() => act('accept')} style={{ flex: 1.3 }} />
        </View>
      ) : (
        <>
          <View style={{ flexDirection: 'row', gap: 11 }}>
            <Button label="Ver rota" icon="map" kind="quiet" onPress={() => router.push({ pathname: '/navigate', params: { ride: ride.id } })} style={{ flex: 1 }} />
            {(ride.status === 'ready' ? ride.store.phone : ride.customer.phone) ? <Button label="Ligar" icon="phone" kind="quiet" onPress={() => Linking.openURL(`tel:${ride.status === 'ready' ? ride.store.phone : ride.customer.phone}`)} style={{ flex: 1 }} /> : null}
          </View>
          {ride.team && ride.status === 'ready' ? <Button label="Saí para entregar" icon="moto" busy={busy === 'advance'} onPress={() => act('advance')} /> : null}
          {ride.status === 'delivering' ? (
            <>
              <Button label="Entregar" onPress={() => setDelivering(true)} />
              {/* Montado só quando aberto: cada tentativa começa limpa. */}
              {delivering ? (
                <DeliverSheet ride={ride} open onClose={() => setDelivering(false)} onDone={async () => {
                  setDelivering(false);
                  router.push(delivered(ride));
                }} />
              ) : null}
            </>
          ) : null}
        </>
      )}
    </View>
  );
}

/** Quanto tempo falta para a corrida passar ao próximo entregador. */
function Turn({ seconds }: { seconds: number }) {
  const [end, setEnd] = useState(() => Date.now() + seconds * 1000);
  const [now, setNow] = useState(Date.now);
  // Cada leitura do servidor acerta o relógio.
  useEffect(() => setEnd(Date.now() + seconds * 1000), [seconds]);
  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(timer);
  }, []);
  const left = Math.max(0, Math.ceil((end - now) / 1000));
  return <Text size={13.5} weight="semibold" color={brand.yellow} center>{left ? `É a sua vez. Responda em ${left} s` : 'Passando para o próximo entregador'}</Text>;
}
