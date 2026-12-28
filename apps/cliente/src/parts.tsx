import { brand, Icon, money, Photo, plural, Text, useTheme } from '@hunger/shared';
import { useRouter } from 'expo-router';
import { Pressable, View } from 'react-native';

import { useCart } from './cart';
import type { Order, Product, SplitLine, Status, StoreSummary } from './types';

export const eta = (range: [number, number] | null) => (range ? `${range[0]}–${range[1]} min` : null);

export function Rating({ value, reviews, size = 13 }: { value: number | null; reviews?: number; size?: number }) {
  if (value === null) return <Text size={size} soft>Loja nova</Text>;
  const label = value.toFixed(1).replace('.', ',');
  return (
    <View accessible accessibilityLabel={`Nota ${label}`} style={{ flexDirection: 'row', alignItems: 'center', gap: 4 }}>
      <Icon name="star" size={size + 1} color={brand.yellow} fill />
      <Text size={size} weight="semibold">{label}</Text>
      {reviews !== undefined ? <Text size={size} soft>({reviews})</Text> : null}
    </View>
  );
}

/** Com escolha obrigatória de preços diferentes, mostra o menor valor possível. */
export function Price({ item, size }: { item: Product; size: number }) {
  return (
    <View style={{ flexDirection: 'row', flexWrap: 'wrap', columnGap: 8, alignItems: 'baseline' }}>
      {item.varies ? <Text size={size - 2} soft>A partir de</Text> : null}
      <Text size={size} weight="bold">{money((item.promo_price ?? item.price) + item.extra)}</Text>
      {item.promo_price !== null ? <Text size={size - 2} soft style={{ textDecorationLine: 'line-through' }}>{money(item.price + item.extra)}</Text> : null}
    </View>
  );
}

function Tag({ text, strong }: { text: string; strong?: boolean }) {
  const theme = useTheme();
  return (
    <View style={{ backgroundColor: strong ? brand.graphite : theme.muted, borderRadius: 8, paddingHorizontal: 9, paddingVertical: 4 }}>
      <Text size={11.5} weight="medium" color={strong ? brand.white : theme.text}>{text}</Text>
    </View>
  );
}

const fee = (store: StoreSummary) => (store.fee_from === null ? null : store.fee_from === 0 ? 'Entrega grátis' : `Entrega a partir de ${money(store.fee_from)}`);

export function StoreCard({ store }: { store: StoreSummary }) {
  const router = useRouter();
  const theme = useTheme();
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={store.name} onPress={() => router.push({ pathname: '/store/[slug]', params: { slug: store.slug } })} style={({ pressed }) => ({ width: 232, borderRadius: 18, borderWidth: 1, borderColor: theme.border, overflow: 'hidden', opacity: pressed ? 0.8 : 1 })}>
      <Photo url={store.cover} height={128} radius={0} style={{ opacity: store.open ? 1 : 0.45 }} />
      <View style={{ padding: 12, gap: 5 }}>
        <Text size={15} weight="semibold" numberOfLines={1}>{store.name}</Text>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
          <Rating value={store.rating} />
          <Text size={13} soft numberOfLines={1} style={{ flex: 1 }}>{[eta(store.eta), store.cuisine].filter(Boolean).join(' · ')}</Text>
        </View>
        <View style={{ flexDirection: 'row' }}>{store.open ? fee(store) ? <Tag text={fee(store)!} /> : null : <Tag text="Fechada agora" strong />}</View>
      </View>
    </Pressable>
  );
}

export function StoreRow({ store }: { store: StoreSummary }) {
  const router = useRouter();
  const theme = useTheme();
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={store.name} onPress={() => router.push({ pathname: '/store/[slug]', params: { slug: store.slug } })} style={({ pressed }) => ({ flexDirection: 'row', gap: 14, alignItems: 'center', paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: theme.border, opacity: pressed ? 0.7 : 1 })}>
      <Photo url={store.cover} size={76} style={{ opacity: store.open ? 1 : 0.45 }} />
      <View style={{ flex: 1, gap: 3 }}>
        <Text size={15} weight="semibold" numberOfLines={1}>{store.name}</Text>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
          <Rating value={store.rating} />
          <Text size={13} soft numberOfLines={1} style={{ flex: 1 }}>{[eta(store.eta), store.cuisine].filter(Boolean).join(' · ')}</Text>
        </View>
        <Text size={12.5} soft numberOfLines={1}>{store.open ? fee(store) ?? 'Só retirada' : 'Fechada agora'}</Text>
      </View>
      {store.promos > 0 ? <Tag text="Promoção" /> : null}
    </Pressable>
  );
}

/** Barra que acompanha quem já escolheu alguma coisa. */
export function CartBar() {
  const router = useRouter();
  const { cart, count, subtotal } = useCart();
  if (!cart) return null;
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={`Ver carrinho, ${plural(count, 'item', 'itens')}, ${money(subtotal)}`} onPress={() => router.push('/cart')} style={({ pressed }) => ({ marginHorizontal: 14, marginVertical: 10, minHeight: 56, borderRadius: 16, backgroundColor: brand.graphite, flexDirection: 'row', alignItems: 'center', gap: 12, paddingHorizontal: 16, opacity: pressed ? 0.85 : 1 })}>
      <View style={{ minWidth: 28, height: 28, borderRadius: 14, paddingHorizontal: 6, backgroundColor: brand.yellow, alignItems: 'center', justifyContent: 'center' }}>
        <Text size={13} weight="bold" color={brand.graphite}>{count}</Text>
      </View>
      <View style={{ flex: 1 }}>
        <Text size={14.5} weight="semibold" color={brand.white}>Ver carrinho</Text>
        <Text size={12} color="#C9CAD0" numberOfLines={1}>{cart.store.name}</Text>
      </View>
      <Text size={15} weight="semibold" color={brand.white}>{money(subtotal)}</Text>
    </Pressable>
  );
}

export function Quantity({ value, onChange, min = 0 }: { value: number; onChange: (value: number) => void; min?: number }) {
  const theme = useTheme();
  const step = (icon: 'minus' | 'plus' | 'trash', label: string, next: number, off = false) => (
    <Pressable accessibilityRole="button" accessibilityLabel={label} disabled={off} hitSlop={6} onPress={() => onChange(next)} style={{ width: 40, height: 40, alignItems: 'center', justifyContent: 'center', opacity: off ? 0.3 : 1 }}>
      <Icon name={icon} size={18} />
    </Pressable>
  );
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', borderRadius: 12, backgroundColor: theme.muted }}>
      {step(value === 1 && min === 0 ? 'trash' : 'minus', value === 1 && min === 0 ? 'Remover' : 'Diminuir', value - 1, value <= min)}
      <Text size={15} weight="semibold" center style={{ minWidth: 22 }}>{value}</Text>
      {step('plus', 'Aumentar', value + 1, value >= 99)}
    </View>
  );
}

export function Totals({ values }: { values: { subtotal: number; fee?: number; discount?: number; total?: number; pickup?: boolean } }) {
  const theme = useTheme();
  const line = (label: string, value: string) => (
    <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
      <Text soft>{label}</Text>
      <Text weight="medium">{value}</Text>
    </View>
  );
  return (
    <View style={{ gap: 8 }}>
      {line('Subtotal', money(values.subtotal))}
      {values.fee !== undefined && !values.pickup ? line('Taxa de entrega', values.fee === 0 ? 'Grátis' : money(values.fee)) : null}
      {values.discount ? line('Desconto', `- ${money(values.discount)}`) : null}
      {values.total !== undefined ? (
        <View style={{ flexDirection: 'row', justifyContent: 'space-between', borderTopWidth: 1, borderTopColor: theme.border, paddingTop: 10 }}>
          <Text size={17} weight="bold">Total</Text>
          <Text size={17} weight="bold">{money(values.total)}</Text>
        </View>
      ) : null}
    </View>
  );
}

const STEPS: Record<'delivery' | 'pickup', [Status, string][]> = {
  delivery: [['new', 'Pedido enviado'], ['confirmed', 'Confirmado pela loja'], ['preparing', 'Em preparo'], ['ready', 'Pronto, aguardando entregador'], ['delivering', 'A caminho'], ['completed', 'Entregue']],
  pickup: [['new', 'Pedido enviado'], ['confirmed', 'Confirmado pela loja'], ['preparing', 'Em preparo'], ['ready', 'Pronto para retirar'], ['completed', 'Retirado']],
};
export const stepsOf = (order: Order) => STEPS[order.type === 'delivery' ? 'delivery' : 'pickup'];
export const isOpen = (order: Order) => order.status !== 'completed' && order.status !== 'cancelled';

/** Quadro da Portaria Senacon 61/2026: quanto do pedido é da loja, do entregador e do Hunger. */
export function Split({ lines, total }: { lines: SplitLine[]; total: number }) {
  const theme = useTheme();
  return (
    <View style={{ gap: 10, borderWidth: 1, borderColor: theme.border, borderRadius: 18, padding: 16 }}>
      <Text weight="semibold" accessibilityRole="header">Para onde vai o seu dinheiro</Text>
      {lines.map((l) => (
        <View key={l.label} accessible style={{ flexDirection: 'row', gap: 12 }}>
          <View style={{ flex: 1 }}><Text>{l.label}</Text>{l.note ? <Text size={12.5} soft>{l.note}</Text> : null}</View>
          <Text weight="medium">{l.cents === null ? 'Pago pela loja' : money(l.cents)}</Text>
        </View>
      ))}
      <View accessible style={{ flexDirection: 'row', justifyContent: 'space-between', borderTopWidth: 1, borderTopColor: theme.border, paddingTop: 10 }}>
        <Text weight="bold">Total</Text>
        <Text weight="bold">{money(total)}</Text>
      </View>
    </View>
  );
}
