import { Empty, Header, Loaded, money, Photo, Screen, Text, useLoad, useTheme } from '@hunger/shared';
import { useRouter } from 'expo-router';
import { Pressable, View } from 'react-native';

import type { Promotion } from '@/types';

export default function Promotions() {
  const router = useRouter();
  const theme = useTheme();
  const load = useLoad<Promotion[]>('/promotions');
  return (
    <Screen header={<Header title="Promoções" />} onRefresh={load.refresh} refreshing={load.refreshing}>
      <Loaded load={load}>
        {(list) =>
          list.length ? (
            list.map((p) => (
              <Pressable key={p.id} accessibilityRole="button" onPress={() => router.push({ pathname: '/store/[slug]', params: { slug: p.store.slug, product: p.id } })} style={{ flexDirection: 'row', gap: 14, alignItems: 'center', paddingBottom: 14, borderBottomWidth: 1, borderBottomColor: theme.border }}>
                <Photo url={p.image} size={84} />
                <View style={{ flex: 1, gap: 2 }}>
                  <Text size={15} weight="semibold">{p.name}</Text>
                  <Text size={13} soft>{p.store.name}</Text>
                  <View style={{ flexDirection: 'row', gap: 8, alignItems: 'baseline' }}>
                    <Text size={15} weight="bold">{money(p.promo_price ?? p.price)}</Text>
                    <Text size={13} soft style={{ textDecorationLine: 'line-through' }}>{money(p.price)}</Text>
                  </View>
                </View>
              </Pressable>
            ))
          ) : (
            <Empty icon="ticket" title="Nenhuma promoção agora" text="Quando uma loja baixar um preço, ele aparece aqui." />
          )
        }
      </Loaded>
    </Screen>
  );
}
