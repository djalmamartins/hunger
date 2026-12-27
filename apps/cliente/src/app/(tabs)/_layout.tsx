import { readJson, TabBar, useSession, writeJson } from '@hunger/shared';
import { Tabs, useRouter } from 'expo-router';
import { useEffect } from 'react';

import { CartBar } from '@/parts';

export default function TabsLayout() {
  const router = useRouter();
  const { account } = useSession();

  // Apresentação só na primeira abertura, e nunca para quem já entrou.
  useEffect(() => {
    if (account) return;
    readJson<boolean>('hunger.welcomed').then((seen) => {
      if (seen) return;
      writeJson('hunger.welcomed', true);
      router.push('/welcome');
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  return (
    <Tabs
      screenOptions={{ headerShown: false }}
      tabBar={({ state, navigateToTab }) => (
        <>
          <CartBar />
          <TabBar
            state={state}
            navigateToTab={navigateToTab}
            items={[
              { name: 'index', label: 'Início', icon: 'home' },
              { name: 'orders', label: 'Pedidos', icon: 'orders' },
              { name: 'favorites', label: 'Favoritos', icon: 'heart' },
              { name: 'profile', label: 'Perfil', icon: 'user' },
            ]}
          />
        </>
      )}>
      <Tabs.Screen name="index" />
      <Tabs.Screen name="orders" />
      <Tabs.Screen name="favorites" />
      <Tabs.Screen name="profile" />
    </Tabs>
  );
}
