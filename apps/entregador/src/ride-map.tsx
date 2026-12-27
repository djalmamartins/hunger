import { LiveMap, usePlace, type Pin } from '@hunger/shared';

import { useSharing } from './sharing';
import type { Ride } from './types';

/** Loja e cliente no mapa, junto com a posição do entregador. */
export function RideMap({ ride }: { ride: Ride }) {
  const { state } = useSharing();
  const city = `${ride.store.city}, ${ride.store.state}, Brasil`;
  const text = (address: string | null, district: string | null) => (address ? [address, district, city].filter(Boolean).join(', ') : null);
  const store = usePlace(null, text(ride.store.address, ride.store.district));
  const customer = usePlace(ride.customer.point, text(ride.customer.address, ride.customer.district));
  const pins: Pin[] = [];
  if (store) pins.push({ id: 'store', point: store, icon: 'store', label: ride.store.name, dark: ride.status === 'delivering' });
  if (customer) pins.push({ id: 'customer', point: customer, icon: 'home', label: ride.customer.name, dark: ride.status === 'ready' });
  // Primeiro da lista: para onde ele vai agora.
  if (ride.status === 'delivering') pins.reverse();
  return <LiveMap pins={pins} me={state === 'on'} height={260} />;
}
