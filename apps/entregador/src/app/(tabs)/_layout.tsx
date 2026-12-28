import { Empty, Screen, TabBar, useSession } from '@hunger/shared';
import { Redirect, Tabs } from 'expo-router';
import { ActivityIndicator } from 'react-native';

import { useCourier } from '@/courier';
import { onRoad, useDesk } from '@/desk';
import { ApplicationStatus } from '@/application-status';

/** Porta de entrada: sem conta vai para a apresentação; sem aprovação nem equipe de loja, para a inscrição; o resto, para as corridas. */
export default function TabsLayout() {
  const { account } = useSession();
  const { profile, failed, reload } = useCourier();
  const { desk } = useDesk();
  if (!account) return <Redirect href="/welcome" />;
  if (!profile) return <Screen>{failed ? <Empty icon="refresh" title="Sem conexão com o Hunger" text="Confira a internet e tente de novo." action="Tentar de novo" onAction={reload} /> : <ActivityIndicator size="large" color="#FFC400" style={{ marginTop: 120 }} />}</Screen>;
  if (!profile.can_work) return <ApplicationStatus profile={profile} />;
  return (
    <Tabs
      screenOptions={{ headerShown: false }}
      tabBar={({ state, navigateToTab }) => (
        <TabBar
          state={state}
          navigateToTab={navigateToTab}
          items={[
            { name: 'index', label: 'Pedidos', icon: 'moto', badge: desk?.available.length },
            { name: 'route', label: 'Rota', icon: 'map', badge: onRoad(desk).length },
            // Quem só entrega para a própria loja combina o pagamento com ela.
            ...(profile.status === 'approved' ? [{ name: 'earnings', label: 'Ganhos', icon: 'bars' as const }] : []),
            { name: 'profile', label: 'Perfil', icon: 'user' },
          ]}
        />
      )}>
      <Tabs.Screen name="index" />
      <Tabs.Screen name="route" />
      <Tabs.Screen name="earnings" />
      <Tabs.Screen name="profile" />
    </Tabs>
  );
}
