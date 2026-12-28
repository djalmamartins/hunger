import { dayAndTime, Empty, Header, Loaded, money, Notice, Photo, Row, Screen, Text, useLoad, useTheme } from '@hunger/shared';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { View } from 'react-native';

import { earned, goodsText } from '@/issue';
import type { Ride } from '@/types';

/** Entrega concluída: o código que o cliente falou e como ele pagou. Na não concluída, o motivo. */
export default function ReceiptScreen() {
  const router = useRouter();
  const { ride: id } = useLocalSearchParams<{ ride: string }>();
  const load = useLoad<Ride[]>('/courier/rides/done');
  const ride = load.data?.find((r) => r.id === id);
  return (
    <Screen header={<Header title={ride ? `Pedido #${ride.number}` : 'Entrega'} />} onRefresh={load.refresh} refreshing={load.refreshing}>
      <Loaded load={load}>{() => (ride ? <Details ride={ride} /> : <Empty icon="search" title="Não achei esta entrega" action="Voltar" onAction={() => router.back()} />)}</Loaded>
    </Screen>
  );
}

function Details({ ride }: { ride: Ride }) {
  const theme = useTheme();
  const { receipt, result } = ride;
  const gain = earned(ride);
  const when = ride.completed_at ? `: ${dayAndTime(ride.completed_at)}` : '';
  const goods = result && goodsText(ride.store.name, result);
  return (
    <>
      <View style={{ flexDirection: 'row', gap: 13, alignItems: 'center' }}>
        <Photo url={ride.store.logo} size={60} />
        <View style={{ flex: 1 }}>
          <Text size={17} weight="semibold">{ride.store.name}</Text>
          <Text size={13} soft>{result ? 'Não concluída' : 'Entregue'}{when}</Text>
          <Text size={13} soft>{ride.customer.name}</Text>
        </View>
      </View>
      {receipt ? (
        <>
          {receipt.code ? (
            <View accessible accessibilityLabel={`Código que o cliente falou: ${[...receipt.code].join(' ')}`} style={{ alignItems: 'center', gap: 4, borderRadius: 18, borderWidth: 1, borderColor: theme.border, backgroundColor: theme.surface, padding: 16 }}>
              <Text size={13.5} soft>Código que o cliente falou</Text>
              <Text size={34} weight="bold" style={{ letterSpacing: 8, marginRight: -8 }}>{receipt.code}</Text>
            </View>
          ) : receipt.released ? (
            <Notice title="Liberada sem código" text="A loja ou a equipe Hunger concluiu esta entrega sem o código do cliente." />
          ) : (
            <Notice title="Código não guardado" text="Esta entrega é de antes de o aplicativo guardar o código." />
          )}
          <View>
            <Row label="Forma de pagamento" value={receipt.payment ?? 'Não registrada'} />
            <Row label="Valor do pedido" value={money(receipt.total)} />
          </View>
        </>
      ) : null}
      {result ? <Notice title={result.label} text="A entrega terminou sem o cliente receber o pedido." /> : null}
      {goods ? <Notice {...goods} /> : null}
      <Row label="Seu ganho" value={gain === null ? 'Combinado com a loja' : money(gain)} />
      <View style={{ gap: 6 }}>
        <Text weight="semibold">Itens</Text>
        {ride.items.map((i, n) => <Text key={n} soft>{i.quantity}x {i.name}{i.options ? ` (${i.options.replaceAll('\n', ' · ')})` : ''}</Text>)}
      </View>
    </>
  );
}
