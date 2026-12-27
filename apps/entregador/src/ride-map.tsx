import { LiveMap, usePlace, type Pin, type Point } from '@hunger/shared';
import { getCurrentPositionAsync, getLastKnownPositionAsync } from 'expo-location';
import { useEffect, useState } from 'react';

import { useSharing } from './sharing';
import type { Ride } from './types';

/** Onde o entregador está, de tempos em tempos, só para o mapa enquadrar o ponto azul. Não sai do aparelho. */
function useMe(on: boolean): Point | null {
  const [me, setMe] = useState<Point | null>(null);
  useEffect(() => {
    if (!on) return setMe(null);
    let active = true;
    const read = async () => {
      const position = (await getLastKnownPositionAsync({ maxAge: 60_000 }).catch(() => null)) ?? (await getCurrentPositionAsync({}).catch(() => null));
      if (active && position) setMe({ lat: position.coords.latitude, lng: position.coords.longitude });
    };
    read();
    const timer = setInterval(read, 20_000);
    return () => {
      active = false;
      clearInterval(timer);
    };
  }, [on]);
  return me;
}

/** Loja e cliente no mapa, junto com a posição do entregador. */
export function RideMap({ ride }: { ride: Ride }) {
  const { state } = useSharing();
  const me = useMe(state === 'on');
  const city = `${ride.store.city}, ${ride.store.state}, Brasil`;
  const text = (address: string | null, district: string | null) => (address ? [address, district, city].filter(Boolean).join(', ') : null);
  const store = usePlace(null, text(ride.store.address, ride.store.district));
  const customer = usePlace(ride.customer.point, text(ride.customer.address, ride.customer.district));
  const pins: Pin[] = [];
  if (store) pins.push({ id: 'store', point: store, icon: 'store', label: ride.store.name, dark: ride.status === 'delivering' });
  if (customer) pins.push({ id: 'customer', point: customer, icon: 'home', label: ride.customer.name, dark: ride.status === 'ready' });
  // Primeiro da lista: para onde ele vai agora.
  if (ride.status === 'delivering') pins.reverse();
  return <LiveMap pins={pins} also={me} me={state === 'on'} height={260} />;
}
