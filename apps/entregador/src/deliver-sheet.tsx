import { api, Button, Choice, errorText, Field, money, Notice, Sheet, Text, Title } from '@hunger/shared';
import { useState } from 'react';
import { ScrollView } from 'react-native';

import type { PaymentMethod, Ride } from './types';

const PAYMENTS: [PaymentMethod, string][] = [['pix', 'Pix'], ['card', 'Cartão'], ['cash', 'Dinheiro']];

/** Fim da entrega: o cliente fala o código e o entregador marca como recebeu. Quem confere o código é o servidor. */
export function DeliverSheet({ ride, open, onClose, onDone }: { ride: Ride; open: boolean; onClose: () => void; onDone: (status: string) => Promise<void> }) {
  const [code, setCode] = useState('');
  const [payment, setPayment] = useState<PaymentMethod | null>(ride.charge?.payment_method ?? null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const change = ride.charge?.change_for ?? null;

  const send = async () => {
    setBusy(true);
    setError(null);
    try {
      const result = await api<{ status: string }>(`/courier/rides/${ride.id}/advance`, { code, payment_method: payment });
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
      <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 22, gap: 14 }}>
        <Title>Entregar o pedido #{ride.number}</Title>
        <Field label="Código do cliente" hint="Peça os 4 números que aparecem no pedido dele." value={code} onChangeText={(v) => setCode(v.replace(/\D/g, '').slice(0, 4))} keyboardType="number-pad" autoComplete="off" maxLength={4} autoFocus />
        {ride.charge ? (
          <>
            <Text weight="semibold">Como você recebeu {money(ride.charge.total)}?</Text>
            {PAYMENTS.map(([key, label]) => (
              <Choice key={key} label={label} detail={key === 'cash' && change ? `Troco para ${money(change)}: devolver ${money(change - ride.charge!.total)}` : undefined} selected={payment === key} onPress={() => setPayment(key)} />
            ))}
          </>
        ) : null}
        <Notice kind="error" text={error} />
        <Button label="Concluir entrega" busy={busy} disabled={code.length !== 4 || !payment} onPress={send} />
        <Button label="Ainda não" kind="quiet" disabled={busy} onPress={onClose} />
      </ScrollView>
    </Sheet>
  );
}
