import { brand, Button, Icon, IconButton, Loaded, Logo, money, Photo, Screen, Text, Title, useLoad, useSession, useTheme } from '@hunger/shared';
import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import { Pressable, ScrollView, View } from 'react-native';
import Svg, { Defs, LinearGradient, Rect, Stop } from 'react-native-svg';

import { useAddresses } from '@/addresses';
import { StoreCard, StoreRow } from '@/parts';
import type { Cuisine, Promotion, StoreSummary } from '@/types';

export default function Home() {
  const router = useRouter();
  const theme = useTheme();
  const { account } = useSession();
  const { current } = useAddresses();
  const stores = useLoad<StoreSummary[]>('/stores');
  const cuisines = useLoad<Cuisine[]>('/cuisines');
  const promotions = useLoad<Promotion[]>('/promotions');
  const refresh = () => {
    stores.refresh();
    cuisines.reload();
    promotions.reload();
  };

  return (
    <Screen padded={false} bottomInset={false} onRefresh={refresh} refreshing={stores.refreshing}>
      <View style={{ paddingHorizontal: 18, gap: 14 }}>
        <View style={{ flexDirection: 'row', alignItems: 'center' }}>
          <View style={{ flex: 1 }}><Logo width={112} /></View>
          <IconButton name="ticket" label="Promoções" onPress={() => router.push('/promotions')} />
        </View>
        <Pressable accessibilityRole="button" onPress={() => router.push(account ? '/addresses' : '/login')} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 44 }}>
          <View style={{ width: 38, height: 38, borderRadius: 19, backgroundColor: '#FFF1C2', alignItems: 'center', justifyContent: 'center' }}><Icon name="pin" size={20} /></View>
          <View style={{ flex: 1 }}>
            <Text size={12} soft>Entregar em</Text>
            <Text size={14.5} weight="semibold" numberOfLines={1}>{current ? `${current.street}, ${current.number}` : 'Escolha o seu endereço'}</Text>
          </View>
          <Icon name="chevron" size={18} />
        </Pressable>
        <Pressable accessibilityRole="search" accessibilityLabel="Buscar pratos e lojas" onPress={() => router.push('/stores')} style={{ minHeight: 50, borderRadius: 14, backgroundColor: theme.muted, flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 14 }}>
          <Icon name="search" size={20} color={theme.textSoft} />
          <Text soft>Buscar pratos, restaurantes...</Text>
        </Pressable>
        <View style={{ borderRadius: 20, overflow: 'hidden', backgroundColor: '#100D0B', height: 172 }}>
          <Image source={require('../../../assets/banner-burger.webp')} style={{ position: 'absolute', right: 0, top: 0, bottom: 0, width: '64%' }} contentFit="cover" />
          <Shade />
          <View style={{ padding: 18, gap: 14, width: '62%', height: '100%', justifyContent: 'center' }}>
            <Text size={19} weight="bold" color={brand.white} maxFontSizeMultiplier={1.15}>Todo dia é um bom dia para pedir</Text>
            <Button label="Pedir agora" onPress={() => router.push('/stores')} style={{ minHeight: 44, alignSelf: 'flex-start' }} />
          </View>
        </View>
      </View>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ paddingHorizontal: 18, gap: 14 }}>
        {(cuisines.data ?? []).map((c) => (
          <Pressable key={c.slug} accessibilityRole="button" accessibilityLabel={c.name} onPress={() => router.push({ pathname: '/stores', params: { cuisine: c.slug } })} style={{ width: 80, alignItems: 'center', gap: 6 }}>
            <Photo url={c.image} size={66} radius={33} />
            <Text size={11.5} center numberOfLines={1}>{c.name}</Text>
          </Pressable>
        ))}
      </ScrollView>
      <Loaded load={stores}>
        {(list) => {
          const featured = list.filter((s) => s.featured);
          const others = list.filter((s) => !s.featured);
          return (
            <>
              {featured.length ? (
                <>
                  <SectionTitle title="Restaurantes em destaque" onPress={() => router.push('/stores')} />
                  <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ paddingHorizontal: 18, gap: 14 }}>{featured.map((s) => <StoreCard key={s.slug} store={s} />)}</ScrollView>
                </>
              ) : null}
              {promotions.data?.length ? (
                <>
                  <SectionTitle title="Promoções" onPress={() => router.push('/promotions')} />
                  <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ paddingHorizontal: 18, gap: 14 }}>{promotions.data.slice(0, 8).map((p) => <PromotionCard key={p.id} item={p} />)}</ScrollView>
                </>
              ) : null}
              {others.length ? (
                <View style={{ paddingHorizontal: 18 }}>
                  <Title>Mais opções para você</Title>
                  {others.map((s) => <StoreRow key={s.slug} store={s} />)}
                </View>
              ) : null}
            </>
          );
        }}
      </Loaded>
    </Screen>
  );
}

/** Escurece a esquerda da foto para o texto do banner continuar legível. */
function Shade() {
  return (
    <Svg style={{ position: 'absolute', right: 0, top: 0, bottom: 0, width: '64%' }} width="64%" height="100%">
      <Defs>
        <LinearGradient id="shade" x1="0" y1="0" x2="1" y2="0">
          <Stop offset="0" stopColor="#100D0B" stopOpacity={1} />
          <Stop offset="0.3" stopColor="#100D0B" stopOpacity={0.8} />
          <Stop offset="0.6" stopColor="#100D0B" stopOpacity={0} />
        </LinearGradient>
      </Defs>
      <Rect width="100%" height="100%" fill="url(#shade)" />
    </Svg>
  );
}

function SectionTitle({ title, onPress }: { title: string; onPress: () => void }) {
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 18, marginBottom: -6 }}>
      <Title>{title}</Title>
      <Text accessibilityRole="link" onPress={onPress} size={13} weight="semibold" style={{ paddingVertical: 10 }}>Ver todos</Text>
    </View>
  );
}

function PromotionCard({ item }: { item: Promotion }) {
  const router = useRouter();
  return (
    <Pressable accessibilityRole="button" onPress={() => router.push({ pathname: '/store/[slug]', params: { slug: item.store.slug, product: item.id } })} style={{ width: 150, gap: 6 }}>
      <Photo url={item.image} height={110} />
      <Text size={13.5} weight="semibold" numberOfLines={1}>{item.name}</Text>
      <Text size={12} soft numberOfLines={1}>{item.store.name}</Text>
      <View style={{ flexDirection: 'row', gap: 6, alignItems: 'baseline' }}>
        <Text size={14} weight="bold">{money(item.promo_price ?? item.price)}</Text>
        <Text size={12} soft style={{ textDecorationLine: 'line-through' }}>{money(item.price)}</Text>
      </View>
    </Pressable>
  );
}
