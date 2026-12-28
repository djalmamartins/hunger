import { api, Button, Choice, errorText, Field, money, Notice, Sheet, Text, Title } from '@hunger/shared';
import { useState } from 'react';
import { ScrollView, View } from 'react-native';

import type { PaymentMethod, Ride } from './types';

const PAYMENTS: [PaymentMethod, string][] = [['pix', 'Pix'], ['card', 'Cartão'], ['cash', 'Dinheiro']];

/** Fim da entrega: o cliente fala o código e o entregador marca como recebeu. Quem confere o código é o servidor. */
export function DeliverSheet({ ride, open, onClose, onDone }: { ride: Ride; open: boolean; onClose: () => void; onDone: (status: string) => Promise<void> }) {
  const [code, setCode] = useState('');
  const [payment, setPayment] = useState<PaymentMethod | null>(!ride.charge || ride.charge.payment_method === 'pix_online' ? null : ride.charge.payment_method);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const paid = !!ride.charge?.paid;
  const change = ride.charge?.change_for ?? null;

  const send = async () => {
    setBusy(true);
    setError(null);
    try {
      const result = await api<{ status: string }>(`/courier/rides/${ride.id}/advance`, { code, payment_method: payment ?? '' });
      await onDone(result.status);
    } catch (e) {
      setError(errorText(e));
      setCode('');
    } finally {
      setBusy(false);
    }
  };

  return (
    <Sheet open={open} onClose={onClose}>
      <ScrollView keyboardShouldPersistTaps="handled" style={{ flexShrink: 1 }} contentContainerStyle={{ padding: 22, paddingBottom: 8, gap: 14 }}>
        <Title>Entregar o pedido #{ride.number}</Title>
        <Field label="Código do cliente" hint="Peça os 4 números que aparecem no pedido dele." value={code} onChangeText={(v) => setCode(v.replace(/\D/g, '').slice(0, 4))} keyboardType="number-pad" autoComplete="off" maxLength={4} autoFocus />
        {paid ? <Notice title="Já pago por Pix" text="Não cobre nada do cliente." /> : ride.charge ? (
          <>
            <Text weight="semibold">Como você recebeu {money(ride.charge.total)}?</Text>
            {PAYMENTS.map(([key, label]) => (
              <Choice key={key} label={label} detail={key === 'cash' && change ? `Troco para ${money(change)}: devolver ${money(change - ride.charge!.total)}` : undefined} selected={payment === key} onPress={() => setPayment(key)} />
            ))}
          </>
        ) : null}
      </ScrollView>
      {/* Fora da rolagem: com o teclado aberto, o erro e os botões continuam à vista. */}
      <View style={{ paddingHorizontal: 22, paddingTop: 8, paddingBottom: 16, gap: 12 }}>
        <Notice kind="error" text={error} />
        <View style={{ flexDirection: 'row', gap: 11 }}>
          <Button label="Ainda não" kind="quiet" disabled={busy} onPress={onClose} style={{ flex: 1 }} />
          <Button label="Concluir entrega" busy={busy} disabled={code.length !== 4 || (!payment && !paid)} onPress={send} style={{ flex: 1.5 }} />
        </View>
      </View>
    </Sheet>
  );
}
