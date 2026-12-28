import { brand, dayAndTime, Empty, Icon, Loaded, money, Photo, plural, Screen, Text, Title, useLoad, useSession, useTheme } from '@hunger/shared';
import { useRouter } from 'expo-router';
import { Pressable, View } from 'react-native';

import { isOpen } from '@/parts';
import { pixPending } from '@/pix';
import type { Order } from '@/types';

export default function Orders() {
  const router = useRouter();
  const { account } = useSession();
  const load = useLoad<Order[]>(account ? '/orders' : null, 20_000);
  if (!account) return <Screen bottomInset={false}><Title>Meus pedidos</Title><Empty icon="orders" title="Entre para ver seus pedidos" action="Entrar" onAction={() => router.push('/login')} /></Screen>;
  return (
    <Screen bottomInset={false} onRefresh={load.refresh} refreshing={load.refreshing}>
      <Text size={22} weight="bold" accessibilityRole="header">Meus pedidos</Text>
      <Loaded load={load}>
        {(list) => {
          const open = list.filter(isOpen);
          const done = list.filter((o) => !isOpen(o));
          if (!list.length) return <Empty icon="orders" title="Nenhum pedido ainda" text="Quando você pedir, acompanha tudo por aqui." action="Ver as lojas" onAction={() => router.push('/stores')} />;
          return (
            <>
              {open.length ? <><Title>Em andamento</Title>{open.map((o) => <OrderCard key={o.id} order={o} />)}</> : null}
              {done.length ? <><Title>Anteriores</Title>{done.map((o) => <OrderCard key={o.id} order={o} />)}</> : null}
            </>
          );
        }}
      </Loaded>
    </Screen>
  );
}

function OrderCard({ order }: { order: Order }) {
  const router = useRouter();
  const theme = useTheme();
  const open = isOpen(order);
  return (
    <Pressable accessibilityRole="button" onPress={() => router.push({ pathname: '/order/[id]', params: { id: order.id } })} style={({ pressed }) => ({ flexDirection: 'row', gap: 12, alignItems: 'center', borderWidth: 1.5, borderColor: open ? brand.yellow : theme.border, borderRadius: 16, padding: 12, opacity: pressed ? 0.7 : 1 })}>
      <Photo url={order.store.logo} size={58} />
      <View style={{ flex: 1, gap: 2 }}>
        <Text size={15} weight="semibold" numberOfLines={1}>{order.store.name}</Text>
        <Text size={12.5} soft>#{order.number} · {dayAndTime(order.steps.new!)}</Text>
        <Text size={13}><Text size={13} weight="semibold" color={order.status === 'cancelled' ? theme.danger : undefined}>{pixPending(order) ?? order.label}</Text> · {plural(order.items.reduce((n, i) => n + i.quantity, 0), 'item', 'itens')} · {money(order.total)}</Text>
      </View>
      <Icon name="right" size={18} color={theme.textSoft} />
    </Pressable>
  );
}
