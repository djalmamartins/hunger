import { AppRoot } from '@hunger/shared';
import { Stack } from 'expo-router';

import { AddressProvider } from '@/addresses';
import { CartProvider } from '@/cart';
import { OrderAlerts } from '@/order-alerts';

export const unstable_settings = { anchor: '(tabs)' };

export default function Layout() {
  return (
    <AppRoot theme="light">
      <AddressProvider>
        <CartProvider>
          <OrderAlerts>
            <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: '#FFFFFF' } }} />
          </OrderAlerts>
        </CartProvider>
      </AddressProvider>
    </AppRoot>
  );
}
