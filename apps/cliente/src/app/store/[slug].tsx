import { api, brand, Button, Check, Chip, dayAndTime, districtKey, errorText, Icon, IconButton, Loaded, money, Notice, Photo, Sheet, Text, Title, useConfirm, useDial, useLoad, useSession, useTheme } from '@hunger/shared';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Pressable, ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { useAddresses } from '@/addresses';
import { useCart } from '@/cart';
import { isFull, missing, pickedOptions, toggle, unitPrice } from '@/choice-rules';
import { CartBar, eta, Price, Quantity, Rating } from '@/parts';
import type { Product, Store } from '@/types';

const TABS = ['Cardápio', 'Avaliações', 'Sobre'] as const;
const DAYS = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];

export default function StoreScreen() {
  const { slug, product: wanted } = useLocalSearchParams<{ slug: string; product?: string }>();
  const theme = useTheme();
  const insets = useSafeAreaInsets();
  const load = useLoad<Store>(`/stores/${encodeURIComponent(slug)}`);
  const [chosen, setChosen] = useState<Product | null>(null);
  const opened = useRef(false);

  // Quem veio de uma promoção já cai no produto.
  useEffect(() => {
    if (!wanted || !load.data || opened.current) return;
    opened.current = true;
    setChosen(load.data.menu.flatMap((c) => c.products).find((p) => p.id === wanted) ?? null);
  }, [wanted, load.data]);

  return (
    <View style={{ flex: 1, backgroundColor: theme.background }}>
      {load.data ? (
        <Content store={load.data} onProduct={setChosen} onFavorite={(favorite) => load.setData({ ...load.data!, favorite })} />
      ) : (
        <View style={{ paddingTop: insets.top + 60 }}><Loaded load={load}>{() => null}</Loaded><Back /></View>
      )}
      <View style={{ paddingBottom: insets.bottom }}><CartBar /></View>
      {load.data ? <ProductSheet store={load.data} product={chosen} onClose={() => setChosen(null)} /> : null}
    </View>
  );
}

function Back() {
  const router = useRouter();
  const insets = useSafeAreaInsets();
  return <View style={{ position: 'absolute', top: insets.top + 6, left: 12 }}><IconButton name="left" label="Voltar" background={brand.white} color={brand.graphite} onPress={() => (router.canGoBack() ? router.back() : router.replace('/'))} /></View>;
}

function Content({ store, onProduct, onFavorite }: { store: Store; onProduct: (p: Product) => void; onFavorite: (on: boolean) => void }) {
  const router = useRouter();
  const theme = useTheme();
  const insets = useSafeAreaInsets();
  const { account } = useSession();
  const { current } = useAddresses();
  const [tab, setTab] = useState<(typeof TABS)[number]>('Cardápio');
  const [category, setCategory] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const area = current && store.areas.find((a) => districtKey(a.district) === districtKey(current.district));

  const favorite = async () => {
    if (!account) return router.push('/login');
    const next = !store.favorite;
    onFavorite(next);
    try {
      await api('/favorites', { store: store.slug, favorite: next });
      setError(null);
    } catch (e) {
      onFavorite(!next);
      setError(errorText(e));
    }
  };

  return (
    <ScrollView contentContainerStyle={{ paddingBottom: 24, width: '100%', maxWidth: 640, alignSelf: 'center' }}>
      <Photo url={store.cover} height={210 + insets.top} radius={0} />
      <Back />
      <View style={{ position: 'absolute', top: insets.top + 6, right: 12 }}><IconButton name="heart" label={store.favorite ? 'Tirar dos favoritos' : 'Salvar nos favoritos'} fill={store.favorite} background={brand.white} color={store.favorite ? '#C4161C' : brand.graphite} onPress={favorite} /></View>
      <View style={{ marginTop: -26, borderTopLeftRadius: 26, borderTopRightRadius: 26, backgroundColor: theme.background, padding: 18, gap: 14 }}>
        <View style={{ gap: 4 }}>
          <Text size={22} weight="bold" accessibilityRole="header">{store.name}</Text>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 8 }}>
            <Rating value={store.rating} reviews={store.reviews} />
            <Text size={13} soft>{[store.cuisine, eta(area ? area.eta : store.eta)].filter(Boolean).join(' · ')}</Text>
          </View>
          <Text size={13} soft>
            {store.delivery === false ? 'Só retirada' : current ? (area ? `Entrega em ${area.district}: ${area.fee ? money(area.fee) : 'grátis'}` : `Não entrega em ${current.district}${store.pickup ? ', mas dá para retirar' : ''}`) : store.fee_from !== null ? `Entrega a partir de ${money(store.fee_from)}` : 'Só retirada'}
            {store.min_order ? ` · Mínimo ${money(store.min_order)}` : ''}
          </Text>
        </View>
        {!store.open ? <Notice text="A loja está fechada agora. Dá para ver o cardápio, mas não pedir." /> : null}
        <Notice kind="error" text={error} />
        <View accessibilityRole="tablist" style={{ flexDirection: 'row', borderBottomWidth: 1, borderBottomColor: theme.border }}>
          {TABS.map((t) => (
            <Pressable key={t} accessibilityRole="tab" accessibilityState={{ selected: tab === t }} onPress={() => setTab(t)} style={{ flex: 1, minHeight: 46, alignItems: 'center', justifyContent: 'center', borderBottomWidth: 3, borderBottomColor: tab === t ? brand.yellow : 'transparent' }}>
              <Text size={14} weight={tab === t ? 'semibold' : 'regular'} soft={tab !== t}>{t}</Text>
            </Pressable>
          ))}
        </View>
        {tab === 'Cardápio' ? (
          <>
            {store.menu.length > 1 ? (
              <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginHorizontal: -18 }} contentContainerStyle={{ gap: 8, paddingHorizontal: 18 }}>
                <Chip label="Tudo" selected={category === null} onPress={() => setCategory(null)} />
                {store.menu.map((c) => <Chip key={c.name} label={c.name} selected={category === c.name} onPress={() => setCategory(c.name)} />)}
              </ScrollView>
            ) : null}
            {store.menu.filter((c) => category === null || c.name === category).map((c) => (
              <View key={c.name}>
                <Title>{c.name}</Title>
                {c.products.map((p) => <ProductRow key={p.id} product={p} onPress={() => onProduct(p)} />)}
              </View>
            ))}
            {!store.menu.length ? <Text soft center>Esta loja ainda não publicou o cardápio.</Text> : null}
          </>
        ) : null}
        {tab === 'Avaliações' ? (
          store.latest_reviews.length ? store.latest_reviews.map((r, i) => (
            <View key={i} style={{ gap: 5, paddingBottom: 14, borderBottomWidth: 1, borderBottomColor: theme.border }}>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                <Text weight="semibold">{r.name}</Text>
                <Text size={12.5} soft>{dayAndTime(r.at)}</Text>
              </View>
              <Rating value={r.rating} />
              {r.comment ? <Text>{r.comment}</Text> : null}
              {r.reply ? <View style={{ backgroundColor: theme.muted, borderRadius: 12, padding: 12 }}><Text size={12.5} weight="semibold">Resposta da loja</Text><Text size={13.5}>{r.reply}</Text></View> : null}
            </View>
          )) : <Text soft center>Ninguém avaliou esta loja ainda.</Text>
        ) : null}
        {tab === 'Sobre' ? <About store={store} /> : null}
      </View>
    </ScrollView>
  );
}

function About({ store }: { store: Store }) {
  const dial = useDial();
  const a = store.address;
  const address = [[a.street, a.number].filter(Boolean).join(', '), a.district, [a.city, a.state].filter(Boolean).join('/')].filter(Boolean).join(' – ');
  return (
    <View style={{ gap: 14 }}>
      {address ? <View style={{ gap: 4 }}><Title>Endereço</Title><Text>{address}</Text></View> : null}
      {store.phone ? <Button label="Ligar para a loja" icon="phone" kind="quiet" onPress={() => dial(store.phone!)} /> : null}
      <View style={{ gap: 6 }}>
        <Title>Horários</Title>
        {DAYS.map((day, i) => {
          const hours = store.hours.filter((h) => h.weekday === i).map((h) => (h.opens === h.closes ? '24 horas' : `${h.opens} às ${h.closes}`));
          return <View key={day} style={{ flexDirection: 'row', justifyContent: 'space-between' }}><Text soft>{day}</Text><Text weight="medium">{hours.join(' e ') || 'Fechada'}</Text></View>;
        })}
      </View>
      {store.areas.length ? (
        <View style={{ gap: 6 }}>
          <Title>Onde entrega</Title>
          {store.areas.map((x) => <View key={x.district} style={{ flexDirection: 'row', justifyContent: 'space-between' }}><Text soft>{x.district}</Text><Text weight="medium">{x.fee ? money(x.fee) : 'Grátis'} · {eta(x.eta)}</Text></View>)}
        </View>
      ) : null}
    </View>
  );
}

function ProductRow({ product, onPress }: { product: Product; onPress: () => void }) {
  const theme = useTheme();
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={`${product.name}, ${product.varies ? 'a partir de ' : ''}${money((product.promo_price ?? product.price) + product.extra)}`} onPress={onPress} style={({ pressed }) => ({ flexDirection: 'row', gap: 14, alignItems: 'center', paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: theme.border, opacity: pressed ? 0.7 : 1 })}>
      <Photo url={product.image} size={82} />
      <View style={{ flex: 1, gap: 3 }}>
        <Text size={15} weight="semibold">{product.name}</Text>
        {product.description ? <Text size={12.5} soft numberOfLines={2}>{product.description}</Text> : null}
        <Price item={product} size={14.5} />
      </View>
      <View style={{ width: 36, height: 36, borderRadius: 11, backgroundColor: brand.yellow, alignItems: 'center', justifyContent: 'center' }}><Icon name="plus" size={20} color={brand.graphite} /></View>
    </Pressable>
  );
}

function ProductSheet({ store, product, onClose }: { store: Store; product: Product | null; onClose: () => void }) {
  // O último produto continua desenhado enquanto o painel desce.
  const last = useRef<Product | null>(null);
  if (product) last.current = product;
  return <Sheet open={product !== null} onClose={onClose}>{last.current ? <ProductForm key={last.current.id} store={store} product={last.current} onClose={onClose} /> : null}</Sheet>;
}

function ProductForm({ store, product, onClose }: { store: Store; product: Product; onClose: () => void }) {
  const theme = useTheme();
  const { cart, add } = useCart();
  const confirm = useConfirm();
  const [quantity, setQuantity] = useState(1);
  const [picked, setPicked] = useState<number[]>([]);
  const unit = unitPrice(product, picked);
  const waiting = missing(product.groups, picked);
  const put = async () => {
    onClose();
    if (cart && cart.store.slug !== store.slug && !(await confirm({ title: 'Começar outro carrinho?', text: `Você já tem itens de ${cart.store.name}. Cada pedido é de uma loja só.`, confirm: `Trocar para ${store.name}`, cancel: 'Manter o carrinho' }))) return;
    add({ slug: store.slug, name: store.name }, { product: product.id, name: product.name, image: product.image, unit, options: pickedOptions(product.groups, picked), quantity });
  };
  return (
    <>
      <ScrollView contentContainerStyle={{ paddingBottom: 12 }}>
        <Photo url={product.image} height={210} radius={0} />
        <View style={{ padding: 18, gap: 10 }}>
          <Text size={20} weight="bold" accessibilityRole="header">{product.name}</Text>
          {product.description ? <Text soft>{product.description}</Text> : null}
          <Price item={product} size={17} />
          {product.groups.map((g) => (
            <View key={g.id} style={{ marginTop: 6 }}>
              <Title>{g.name}</Title>
              <Text size={12.5} soft>{[g.rule, g.note].filter(Boolean).join('. ')}</Text>
              {g.options.map((o) => {
                const checked = picked.includes(o.id);
                // Sem preço de venda, a escolha obrigatória já é o preço; nos outros casos ela soma.
                const price = o.price ? `  ${g.min && !product.price ? '' : '+ '}${money(o.price)}` : '';
                return <Check key={o.id} label={o.name + price} checked={checked} disabled={!checked && isFull(g, picked)} onChange={() => setPicked((l) => toggle(g, l, o.id))} />;
              })}
            </View>
          ))}
        </View>
      </ScrollView>
      <View style={{ flexDirection: 'row', gap: 12, alignItems: 'center', padding: 14, borderTopWidth: 1, borderTopColor: theme.border }}>
        <Quantity value={quantity} min={1} onChange={setQuantity} />
        <Button label={!store.open ? 'Loja fechada' : waiting ? `Falta escolher: ${waiting.name}` : `Adicionar ${money(unit * quantity)}`} disabled={!store.open || waiting !== null} onPress={put} style={{ flex: 1 }} />
      </View>
    </>
  );
}
