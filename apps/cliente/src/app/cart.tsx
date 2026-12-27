import { Button, Empty, Header, money, Photo, Screen, Text, useConfirm, useSession, useTheme } from '@hunger/shared';
import { useRouter } from 'expo-router';
import { View } from 'react-native';

import { useCart } from '@/cart';
import { Quantity, Totals } from '@/parts';

export default function CartScreen() {
  const router = useRouter();
  const theme = useTheme();
  const confirm = useConfirm();
  const { account } = useSession();
  const { cart, subtotal, setQuantity, clear } = useCart();
  if (!cart) {
    return <Screen header={<Header title="Meu pedido" />}><Empty icon="bag" title="Seu carrinho está vazio" text="Escolha uma loja e monte o seu pedido." action="Ver as lojas" onAction={() => router.replace('/stores')} /></Screen>;
  }
  const empty = async () => {
    if (await confirm({ title: 'Esvaziar o carrinho?', confirm: 'Esvaziar', danger: true })) clear();
  };
  return (
    <Screen
      header={<Header title="Meu pedido" />}
      footer={<Button label={account ? 'Continuar' : 'Entrar para continuar'} icon="arrow" onPress={() => router.push(account ? '/checkout' : '/login')} />}>
      <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
        <Text size={16} weight="semibold" style={{ flex: 1 }}>{cart.store.name}</Text>
        <Text accessibilityRole="button" onPress={empty} size={13} weight="medium" style={{ paddingVertical: 12, paddingLeft: 12 }}>Esvaziar</Text>
      </View>
      {cart.lines.map((l) => (
        <View key={l.key} style={{ flexDirection: 'row', gap: 12, alignItems: 'center', paddingBottom: 14, borderBottomWidth: 1, borderBottomColor: theme.border }}>
          <Photo url={l.image} size={64} />
          <View style={{ flex: 1, gap: 2 }}>
            <Text size={14.5} weight="semibold">{l.name}</Text>
            {l.options.length ? <Text size={12.5} soft>{l.options.map((o) => o.name).join(', ')}</Text> : null}
            <Text size={14} weight="medium">{money(l.unit * l.quantity)}</Text>
          </View>
          <Quantity value={l.quantity} onChange={(q) => setQuantity(l.key, q)} />
        </View>
      ))}
      <Button label="Adicionar mais itens" icon="plus" kind="quiet" onPress={() => router.push({ pathname: '/store/[slug]', params: { slug: cart.store.slug } })} />
      <Totals values={{ subtotal }} />
      <Text size={12.5} soft>A taxa de entrega aparece na próxima tela, conforme o seu bairro.</Text>
    </Screen>
  );
}
