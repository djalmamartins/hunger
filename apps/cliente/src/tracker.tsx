import { distance, distanceText, LiveMap, Text, usePlace, type Pin } from '@hunger/shared';
import { View } from 'react-native';

import type { Order } from './types';

/** Endereço do pedido por extenso, para achar o ponto quando ele não foi marcado no mapa. */
export const addressText = (order: Order): string | null => (order.address ? `${order.address.street}, ${order.address.number}, ${order.address.district}, ${order.address.city}, ${order.address.state}, Brasil` : null);

/** Onde está o entregador, com o pedido a caminho. */
export function Tracker({ order }: { order: Order }) {
  const home = usePlace(order.tracking?.destination, order.tracking ? addressText(order) : null);
  const courier = order.tracking?.courier ?? null;
  if (!order.tracking) return null;
  if (!courier) return <Text size={13} soft center>Quando o entregador compartilhar a posição, ele aparece aqui no mapa.</Text>;
  // Parou de chegar posição nova: diz a idade dela em vez de parecer que o entregador está parado.
  const minutes = Math.floor((Date.now() - Date.parse(courier.at)) / 60_000);
  const pins: Pin[] = [{ id: 'courier', point: courier, icon: 'moto', label: 'Entregador' }, ...(home ? [{ id: 'home', point: home, icon: 'home' as const, label: 'Seu endereço', dark: true }] : [])];
  return (
    <View style={{ gap: 8 }}>
      <LiveMap pins={pins} />
      {home ? <Text weight="semibold" center>O entregador está a cerca de {distanceText(distance(courier, home))} de você, em linha reta</Text> : null}
      {minutes >= 1 ? <Text size={12.5} soft center>Posição de {minutes} min atrás</Text> : null}
    </View>
  );
}
