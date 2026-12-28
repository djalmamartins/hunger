import { api, brand, Button, clock, firstName, Icon, money, Notice, Text, useAction, useDial, useTheme } from '@hunger/shared';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

import { DeliverSheet } from './deliver-sheet';
import { useDesk } from './desk';
import type { Result, Ride } from './types';

/** Abre o discador. Com um problema aberto, a ligação conta como tentativa de contato. */
export function useCallCustomer() {
  const dial = useDial();
  const { reload } = useDesk();
  return async (ride: Ride): Promise<void> => {
    if (!ride.customer.phone || !(await dial(ride.customer.phone)) || !ride.issue) return;
    await api(`/courier/rides/${ride.id}/call`, {});
    await reload();
  };
}

export function AtDoor() {
  const theme = useTheme();
  return (
    <View accessible style={{ flexDirection: 'row', gap: 10, alignItems: 'center', backgroundColor: theme.muted, borderRadius: 12, padding: 12 }}>
      <Icon name="home" size={20} color={brand.yellow} />
      <View style={{ flex: 1 }}>
        <Text size={13.5} weight="semibold">Entrega na porta</Text>
        <Text size={12.5} soft>O cliente pediu para receber na porta.</Text>
      </View>
    </View>
  );
}

/** Botões na porta do cliente: avisar que chegou, entregar com o código ou contar um problema. */
export function DeliveryActions({ ride, onDone }: { ride: Ride; onDone: () => void }) {
  const router = useRouter();
  const { reload } = useDesk();
  const { busy, error, run } = useAction();
  const [delivering, setDelivering] = useState(false);
  const deliver = () => setDelivering(true);
  const problem = () => router.push({ pathname: '/problem', params: { ride: ride.id } });
  const arrive = () =>
    run(async () => {
      await api(`/courier/rides/${ride.id}/arrive`, {});
      await reload();
    });
  return (
    <>
      <Notice kind="error" text={error} />
      {ride.issue ? (
        <>
          <Notice title={ride.issue.label} text={ride.issue.customer_coming_at ? `${firstName(ride.customer.name)} avisou que está indo.` : ride.issue.hint} />
          <Button label="Ver o que fazer" onPress={problem} />
          <Button label="Entregar" kind="quiet" onPress={deliver} />
        </>
      ) : ride.arrived_at === null ? (
        <View style={{ flexDirection: 'row', gap: 11 }}>
          <Button label="Cheguei" icon="pin" busy={busy} onPress={arrive} style={{ flex: 1.3 }} />
          <Button label="Entregar" kind="quiet" onPress={deliver} style={{ flex: 1 }} />
        </View>
      ) : (
        <>
          {ride.arrived_at ? <Text size={13} soft={!ride.customer_coming_at} center>{ride.customer_coming_at ? `${firstName(ride.customer.name)} avisou que está indo.` : `Avisamos ${firstName(ride.customer.name)} às ${clock(ride.arrived_at)} que você chegou.`}</Text> : null}
          <Button label="Entregar" onPress={deliver} />
        </>
      )}
      {!ride.issue && ride.issue_reasons?.length ? <Button label="Tive um problema" kind="quiet" onPress={problem} /> : null}
      {/* Montado só quando aberto: cada tentativa começa limpa. */}
      {delivering ? (
        <DeliverSheet ride={ride} open onClose={() => setDelivering(false)} onDone={async () => {
          setDelivering(false);
          onDone();
        }} />
      ) : null}
    </>
  );
}

/** Na não concluída, o ganho dela e o da volta, depois que a loja confirma que recebeu. */
export const earned = (r: Ride) => (r.result ? (r.result.earning === null ? null : r.result.earning + (r.result.goods === 'returned' ? (r.result.return_fee ?? 0) : 0)) : r.earning);

export function SupportButton() {
  const dial = useDial();
  const phone = useDesk().desk?.support_phone;
  return phone ? <Button label="Falar com a equipe Hunger" icon="phone" kind="quiet" onPress={() => dial(phone)} /> : null;
}

/** O que fazer com a comida depois de uma entrega não concluída. */
export function goodsText(store: string, { goods, decide_until, return_fee }: Result): { title: string; text: string } | null {
  if (goods === null) return null;
  if (goods === 'returned') return { title: `${store} recebeu o pedido de volta`, text: 'Obrigado por levar.' };
  if (goods === 'return') return { title: `${store} pediu o pedido de volta`, text: return_fee ? `Pela volta, você ganha mais ${money(return_fee)}.` : 'Leve o pedido até a loja.' };
  if (goods === 'discard') return { title: 'O pedido não precisa voltar', text: `${store} não quer o pedido de volta. Você já pode seguir.` };
  return { title: `${store} está decidindo sobre o pedido`, text: `${decide_until ? `A resposta vem até ${clock(decide_until)}. ` : ''}Guarde o pedido com você até lá.` };
}

/** Entrega não concluída que ainda pede algo dele. */
export function ClosedCard({ ride }: { ride: Ride }) {
  const theme = useTheme();
  const router = useRouter();
  const goods = ride.result && goodsText(ride.store.name, ride.result);
  if (!ride.result || !goods) return null;
  return (
    <View style={{ backgroundColor: theme.surface, borderWidth: 1, borderColor: brand.yellow, borderRadius: 18, padding: 15, gap: 12 }}>
      <Text size={12.5} soft>#{ride.number} · Entrega não concluída</Text>
      <View>
        <Text size={15.5} weight="semibold">{goods.title}</Text>
        <Text size={13.5} soft>{goods.text}</Text>
      </View>
      {ride.result.goods === 'return' ? <Button label="Ver caminho até a loja" icon="map" onPress={() => router.push({ pathname: '/navigate', params: { ride: ride.id } })} /> : null}
      <Button label="Ver detalhes" kind="quiet" onPress={() => router.push({ pathname: '/problem', params: { ride: ride.id } })} />
    </View>
  );
}
