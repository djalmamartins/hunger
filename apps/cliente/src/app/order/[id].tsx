import { api, brand, Button, clock, dayAndTime, errorText, Field, Header, Icon, Loaded, money, Notice, Screen, SpokenCode, Text, Title, useAction, useConfirm, useDial, useLoad, useTheme } from '@hunger/shared';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, View } from 'react-native';

import { useOrderAlerts } from '@/order-alerts';
import { arrivedTitle, courierName } from '@/order-alerts-rules';
import { isOpen, Rating, Split, stepsOf, Totals } from '@/parts';
import { PixCard, pixPending } from '@/pix';
import { Tracker } from '@/tracker';
import type { Arrival, Order } from '@/types';

export default function OrderScreen() {
  const { id, fresh } = useLocalSearchParams<{ id: string; fresh?: string }>();
  const load = useLoad<Order>(`/orders/${id}`, 8000);
  const { follow } = useOrderAlerts();
  const order = load.data;
  useEffect(() => {
    if (order) follow(order);
  }, [order, follow]);
  const arrived = order?.status === 'delivering' && !!order.arrival;
  return (
    <Screen header={<Header title={load.data ? `Pedido #${load.data.number}` : 'Pedido'} />} onRefresh={load.refresh} refreshing={load.refreshing} footer={arrived ? <ArrivalActions order={order} onChange={load.setData} /> : undefined}>
      <Loaded load={load}>{(order) => <Detail order={order} fresh={!!fresh} onChange={load.setData} />}</Loaded>
    </Screen>
  );
}

function headline(order: Order): string {
  if (order.failed) return 'Entrega não concluída';
  if (order.status === 'cancelled') return 'Pedido cancelado';
  if (order.status === 'completed') return order.type === 'delivery' ? 'Pedido entregue' : 'Pedido retirado';
  if (order.status === 'delivering') return 'Seu pedido está a caminho!';
  if (order.status === 'ready') return order.type === 'delivery' ? 'Pronto, aguardando entregador' : 'Pronto para retirar!';
  if (order.status === 'preparing') return 'Seu pedido está em preparo';
  return order.status === 'confirmed' ? 'A loja confirmou o pedido' : pixPending(order) ?? 'Aguardando a loja confirmar';
}

function Detail({ order, fresh, onChange }: { order: Order; fresh: boolean; onChange: (o: Order) => void }) {
  const router = useRouter();
  const theme = useTheme();
  const confirm = useConfirm();
  const dial = useDial();
  const { record } = useOrderAlerts();
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const steps = stepsOf(order);
  const at = steps.findIndex(([s]) => s === order.status);
  const arrival = order.status === 'delivering' ? order.arrival : null;
  const unpaid = pixPending(order) !== null;
  const late = isOpen(order) && Date.parse(order.eta[1]) < Date.now();

  const cancel = async () => {
    if (!(await confirm({ title: 'Cancelar este pedido?', text: order.pix?.state === 'waiting' ? 'Se você já pagou o Pix, toque antes em Já paguei: assim a loja confere e devolve.' : order.pix ? 'A loja vai conferir se o seu Pix caiu e devolver o valor.' : 'A loja ainda não confirmou, então dá para cancelar sem custo.', confirm: 'Cancelar pedido', cancel: 'Manter o pedido', danger: true }))) return;
    setBusy(true);
    try {
      const cancelled = await api<Order>(`/orders/${order.id}/cancel`, {});
      // Quem cancelou já sabe: só anota, sem aviso.
      record(cancelled);
      onChange(cancelled);
      setError(null);
    } catch (e) {
      setError(errorText(e));
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <View style={{ alignItems: 'center', gap: 6, paddingVertical: 8 }}>
        <View style={{ width: 84, height: 84, borderRadius: 42, backgroundColor: order.status === 'cancelled' ? theme.muted : brand.yellow, alignItems: 'center', justifyContent: 'center', marginBottom: 6 }}>
          <Icon name={order.status === 'cancelled' ? 'close' : order.status === 'delivering' ? 'moto' : order.status === 'preparing' ? 'cutlery' : order.pix?.state === 'waiting' ? 'coin' : isOpen(order) && (!fresh || unpaid) ? 'clock' : 'check'} size={40} color={brand.graphite} />
        </View>
        {fresh && order.status === 'new' && !unpaid ? <Text size={13} weight="semibold">Pedido realizado com sucesso</Text> : null}
        <Text size={20} weight="bold" center accessibilityRole="header" accessibilityLiveRegion="polite">{arrival ? arrivedTitle(order) : headline(order)}</Text>
        {arrival ? <Text soft center>Está com o seu pedido da {order.store.name}.</Text> : isOpen(order) && !unpaid ? (
          <Text soft center>{late ? 'Está demorando mais que o previsto. Se precisar, ligue para a loja.' : `Previsão: ${clock(order.eta[0])} a ${clock(order.eta[1])}`}</Text>
        ) : null}
        {order.status === 'cancelled' && order.cancel_reason ? <Text soft center>{order.failed ? order.cancel_reason : `Motivo: ${order.cancel_reason}`}</Text> : null}
      </View>
      <Notice kind="error" text={error} />

      {order.pix && (unpaid || !isOpen(order) && order.status !== 'completed') ? <PixCard order={order} pix={order.pix} onChange={onChange} /> : null}

      {order.delivery_code ? <SpokenCode title={order.type === 'delivery' ? 'Código de entrega' : 'Código de retirada'} code={order.delivery_code} hint={arrival ? 'Fale o código só com o pedido na sua frente. Ele confirma que o pedido chegou até você.' : order.type === 'delivery' ? 'Fale este código ao entregador quando ele chegar com o pedido, não antes.' : 'Fale este código na loja para retirar o pedido.'} /> : null}

      {arrival ? <Waiting order={order} arrival={arrival} /> : <Tracker order={order} />}

      {order.status !== 'cancelled' ? (
        <View style={{ borderWidth: 1, borderColor: theme.border, borderRadius: 18, padding: 16 }}>
          {steps.map(([status, label], i) => {
            const done = i <= at;
            const now = i === at && isOpen(order);
            return (
              <View key={status} accessible accessibilityLabel={`${label}${done ? ', feito' : ''}`} style={{ flexDirection: 'row', gap: 14, minHeight: i === steps.length - 1 ? 26 : 44 }}>
                <View style={{ alignItems: 'center' }}>
                  <View style={{ width: 24, height: 24, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: done ? brand.yellow : theme.muted }}>{done ? <Icon name="check" size={15} color={brand.graphite} /> : null}</View>
                  {i < steps.length - 1 ? <View style={{ flex: 1, width: 3, backgroundColor: i < at ? brand.yellow : theme.muted }} /> : null}
                </View>
                <Text size={14.5} weight={now ? 'bold' : done ? 'medium' : 'regular'} soft={!done} style={{ flex: 1 }}>{label}</Text>
                <Text size={13} soft>{done && order.steps[status] ? clock(order.steps[status]!) : ''}</Text>
              </View>
            );
          })}
        </View>
      ) : null}

      {order.courier && order.status === 'delivering' ? (
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: theme.muted, borderRadius: 16, padding: 14 }}>
          <View style={{ width: 46, height: 46, borderRadius: 23, backgroundColor: brand.yellow, alignItems: 'center', justifyContent: 'center' }}><Icon name="moto" size={24} color={brand.graphite} /></View>
          <View><Text weight="semibold">{order.courier}</Text><Text size={13} soft>Seu entregador</Text></View>
        </View>
      ) : null}

      {order.can_review ? <Review order={order} onChange={onChange} /> : null}
      {order.rating !== null ? <View style={{ flexDirection: 'row', gap: 8, alignItems: 'center' }}><Text soft>Sua nota</Text><Rating value={order.rating} /></View> : null}

      <Title>{order.store.name}</Title>
      <View style={{ gap: 10 }}>
        {order.items.map((i, n) => (
          <View key={n} style={{ flexDirection: 'row', gap: 10 }}>
            <Text weight="semibold">{i.quantity}x</Text>
            <View style={{ flex: 1 }}><Text>{i.name}</Text>{i.options ? <Text size={12.5} soft>{i.options}</Text> : null}</View>
            <Text weight="medium">{money(i.total)}</Text>
          </View>
        ))}
      </View>
      {order.notes ? <Text soft>Observação: {order.notes}</Text> : null}
      <Totals values={{ ...order, pickup: order.type !== 'delivery' }} />
      {order.split?.length ? <Split lines={order.split} total={order.total} /> : null}
      <Text soft>Pagamento: {order.payment}{order.pix?.state === 'paid' ? ', já pago' : ''}{order.change_for ? `, troco para ${money(order.change_for)}` : ''}</Text>
      {order.address ? <Text soft>Entrega em {[order.address.street, order.address.number, order.address.complement].filter(Boolean).join(', ')} – {order.address.district}</Text> : null}
      <Text size={12.5} soft>Pedido feito: {dayAndTime(order.steps.new!)}</Text>

      {isOpen(order) && !arrival && order.store.phone ? <Button label="Ligar para a loja" icon="phone" kind="quiet" onPress={() => dial(order.store.phone!)} /> : null}
      {order.can_cancel ? <Button label="Cancelar pedido" kind="danger" busy={busy} onPress={cancel} /> : null}
      {!isOpen(order) ? <Button label="Pedir de novo nesta loja" icon="refresh" kind="quiet" onPress={() => router.push({ pathname: '/store/[slug]', params: { slug: order.store.slug } })} /> : null}
    </>
  );
}

/** Até quando o entregador espera, e o que falta para receber. */
function Waiting({ order, arrival }: { order: Order; arrival: Arrival }) {
  const until = arrival.wait_until;
  const over = until !== null && Date.parse(until) <= Date.now();
  const time = until && clock(until).replace(':', 'h');
  return (
    <>
      {arrival.message ? <Notice text={arrival.message} /> : null}
      {until ? <Notice title={over ? `O tempo de espera acabou às ${time}` : `${courierName(order)} espera até ${time}`} text={over ? 'A entrega pode ser encerrada a qualquer momento.' : 'Depois disso, a entrega pode ser encerrada.'} /> : null}
    </>
  );
}

function ArrivalActions({ order, onChange }: { order: Order; onChange: (o: Order) => void }) {
  const { busy, error, run } = useAction();
  const dial = useDial();
  const going = order.at_door ? 'Estou indo abrir' : 'Estou descendo';
  return (
    <>
      <Notice kind="error" text={error} />
      {order.arrival?.coming_at ? <Text weight="semibold" center accessibilityLiveRegion="polite">Avisamos que você está indo.</Text> : <Button label={going} busy={busy} onPress={() => run(async () => onChange(await api<Order>(`/orders/${order.id}/coming`, {})))} />}
      {order.store.phone ? <Button label="Falar com a loja" icon="phone" kind="quiet" onPress={() => dial(order.store.phone!)} /> : null}
    </>
  );
}

function Review({ order, onChange }: { order: Order; onChange: (o: Order) => void }) {
  const [rating, setRating] = useState(0);
  const [comment, setComment] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const theme = useTheme();
  const send = async () => {
    setBusy(true);
    try {
      onChange(await api<Order>(`/orders/${order.id}/review`, { rating, comment }));
    } catch (e) {
      setError(errorText(e));
      setBusy(false);
    }
  };
  return (
    <View style={{ borderWidth: 1.5, borderColor: brand.yellow, borderRadius: 18, padding: 16, gap: 12 }}>
      <Title>O que achou do pedido?</Title>
      <View style={{ flexDirection: 'row', gap: 6 }}>
        {[1, 2, 3, 4, 5].map((n) => (
          <Pressable key={n} accessibilityRole="button" accessibilityLabel={`${n} de 5 estrelas`} accessibilityState={{ selected: rating === n }} onPress={() => setRating(n)} style={{ width: 46, height: 46, alignItems: 'center', justifyContent: 'center' }}>
            <Icon name="star" size={34} fill={n <= rating} color={n <= rating ? brand.yellow : theme.textSoft} />
          </Pressable>
        ))}
      </View>
      {rating ? <><Field label="Comentário (opcional)" value={comment} onChangeText={setComment} multiline maxLength={500} /><Notice kind="error" text={error} /><Button label="Enviar avaliação" busy={busy} onPress={send} /></> : null}
    </View>
  );
}
