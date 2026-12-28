import { api, ApiError, Button, Choice, errorText, Field, Header, Loaded, money, Notice, phoneMask, requestKey, Screen, Text, Title, useLoad, useSession, type IconName } from '@hunger/shared';
import { Redirect, useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, View } from 'react-native';

import { useAddresses } from '@/addresses';
import { useCart } from '@/cart';
import { toItems, type Cart } from '@/cart-rules';
import { useOrderAlerts } from '@/order-alerts';
import { eta, Totals } from '@/parts';
import type { Order, Quote, Store } from '@/types';

const ONLINE = 'pix_online';
const PAYMENT_ICONS: Record<string, IconName> = { pix_online: 'coin', pix: 'coin', card: 'card', cash: 'money' };

export default function CheckoutScreen() {
  const { account } = useSession();
  const { cart } = useCart();
  const load = useLoad<Store>(cart ? `/stores/${cart.store.slug}` : null);
  if (!account || !cart) return <Redirect href="/cart" />;
  return load.data ? <Checkout store={load.data} cart={cart} /> : <Screen header={<Header title="Finalizar pedido" />}><Loaded load={load}>{() => null}</Loaded></Screen>;
}

function Checkout({ store, cart }: { store: Store; cart: Cart }) {
  const router = useRouter();
  const account = useSession().account!;
  const { clear } = useCart();
  const { record } = useOrderAlerts();
  const { current } = useAddresses();
  const delivers = store.delivery !== false && store.areas.length > 0;
  const [type, setType] = useState<'delivery' | 'pickup'>(delivers || !store.pickup ? 'delivery' : 'pickup');
  const [name, setName] = useState(account.name);
  const [phone, setPhone] = useState(phoneMask(account.phone));
  const [payment, setPayment] = useState('');
  const [change, setChange] = useState('');
  const [notes, setNotes] = useState('');
  const [typed, setTyped] = useState('');
  const [coupon, setCoupon] = useState('');
  const [quote, setQuote] = useState<Quote | null>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const attempt = useRef({ body: '', key: '' });

  const district = type === 'delivery' ? (current?.district ?? '') : '';
  const waitingAddress = type === 'delivery' && !current;
  useEffect(() => {
    let active = true;
    setQuote(null);
    setProblem(null);
    if (waitingAddress) return;
    api<Quote>('/quote', { store: cart.store.slug, items: toItems(cart), type, district, coupon }).then((q) => active && setQuote(q), (e) => active && setProblem(errorText(e)));
    return () => {
      active = false;
    };
  }, [cart, type, district, coupon, waitingAddress]);

  const send = async () => {
    if (busy) return;
    const body = {
      store: cart.store.slug, items: toItems(cart), type, coupon, notes, customer_name: name, customer_phone: phone, payment_method: payment, change_for: payment === 'cash' ? change : '',
      ...(type === 'delivery' && current ? { street: current.street, address_number: current.number, complement: current.complement ?? '', district: current.district, zipcode: current.zipcode ?? '', city: current.city, state: current.state, ...current.point, at_door: current.at_door ? '1' : '0' } : {}),
    };
    // A mesma chave acompanha o mesmo pedido: se a internet cair no meio, tentar de novo não cria outro.
    const text = JSON.stringify(body);
    if (attempt.current.body !== text) attempt.current = { body: text, key: requestKey() };
    setBusy(true);
    setError(null);
    try {
      const order = await api<Order>('/orders', { ...body, request_key: attempt.current.key });
      router.dismissAll();
      router.push({ pathname: '/order/[id]', params: { id: order.id, fresh: '1' } });
      clear();
      record(order, true);
    } catch (e) {
      setError(e instanceof ApiError && e.code === 'offline' ? 'A conexão caiu antes da resposta. Pode tocar de novo: o pedido não sai em dobro.' : errorText(e));
      setBusy(false);
    }
  };

  const missing = !store.open ? 'Loja fechada agora' : !delivers && !store.pickup ? 'Loja sem entrega nem retirada' : waitingAddress ? 'Escolha o endereço' : !payment ? 'Escolha o pagamento' : null;
  return (
    <Screen
      header={<Header title="Finalizar pedido" />}
      footer={
        <>
          <Notice kind="error" text={error} />
          <Button label={missing ?? (quote ? `${payment === ONLINE ? 'Pedir e pagar' : 'Fazer pedido'} · ${money(quote.total)}` : 'Fazer pedido')} busy={busy} disabled={!!missing || !quote} onPress={send} />
        </>
      }>
      <Title>Como você quer receber?</Title>
      <View style={{ gap: 10 }}>
        {delivers ? <Choice icon="moto" label="Entrega" detail={current ? `${current.street}, ${current.number} – ${current.district}` : 'Adicione um endereço'} selected={type === 'delivery'} onPress={() => setType('delivery')} /> : null}
        {store.pickup ? <Choice icon="store" label="Retirar na loja" detail={[store.address.street, store.address.number].filter(Boolean).join(', ') || undefined} selected={type === 'pickup'} onPress={() => setType('pickup')} /> : null}
        {type === 'delivery' ? <Button label={current ? 'Trocar endereço' : 'Adicionar endereço'} icon="pin" kind="quiet" onPress={() => router.push('/addresses')} /> : null}
        {type === 'delivery' && current ? <Text size={13} soft>{current.at_door ? 'O entregador leva até a sua porta.' : 'Entregamos na portaria ou no portão. Avisamos quando o entregador chegar.'}</Text> : null}
      </View>
      <Notice kind="error" text={problem} />
      {quote ? <Text soft>Previsão: {eta(quote.eta)}</Text> : null}

      <Title>Quem recebe</Title>
      <Field label="Nome" value={name} onChangeText={setName} autoComplete="name" />
      <Field label="Celular com DDD" value={phone} onChangeText={(v) => setPhone(phoneMask(v))} keyboardType="phone-pad" autoComplete="tel" />

      {store.payments.some((p) => p.key === ONLINE) ? (
        <>
          <Title>Pagar agora</Title>
          <Choice icon="coin" label="Pix" detail="Você copia o código e paga no seu banco" selected={payment === ONLINE} onPress={() => setPayment(ONLINE)} />
        </>
      ) : null}
      <Title>{store.payments.some((p) => p.key === ONLINE) ? 'Pagar' : 'Pagamento'} {type === 'delivery' ? 'na entrega' : 'na retirada'}</Title>
      <View style={{ gap: 10 }}>
        {store.payments.filter((p) => p.key !== ONLINE).map((p) => <Choice key={p.key} icon={PAYMENT_ICONS[p.key] ?? 'wallet'} label={p.label.replace(' na entrega', '')} selected={payment === p.key} onPress={() => setPayment(p.key)} />)}
      </View>
      {payment === 'cash' ? <Field label="Troco para quanto? (opcional)" placeholder="Ex.: 100,00" value={change} onChangeText={setChange} keyboardType="decimal-pad" /> : null}

      <Title>Cupom e observação</Title>
      <View style={{ flexDirection: 'row', gap: 10, alignItems: 'flex-end' }}>
        <Field label="Cupom" value={typed} onChangeText={setTyped} autoCapitalize="characters" autoCorrect={false} style={{ flex: 1 }} />
        <Button label={coupon ? 'Tirar' : 'Aplicar'} kind="quiet" disabled={!coupon && !typed.trim()} onPress={() => (coupon ? (setCoupon(''), setTyped('')) : setCoupon(typed.trim()))} />
      </View>
      <Field label="Observação para a loja (opcional)" value={notes} onChangeText={setNotes} multiline maxLength={255} />

      {quote ? <Totals values={{ ...quote, pickup: type === 'pickup' }} /> : !problem && !waitingAddress ? <ActivityIndicator /> : null}
    </Screen>
  );
}
