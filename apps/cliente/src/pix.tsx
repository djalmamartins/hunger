import { api, brand, Button, clock, money, Notice, Text, useAction, useTheme } from '@hunger/shared';
import { setStringAsync } from 'expo-clipboard';
import { useState } from 'react';
import { View } from 'react-native';

import type { Order, Pix } from './types';

/** O que falta no Pix de um pedido novo, ou nulo quando não falta nada. */
export function pixPending(order: Order): string | null {
  if (order.status !== 'new') return null;
  return order.pix?.state === 'waiting' ? 'Falta pagar o Pix' : order.pix?.state === 'checking' ? 'Conferindo o seu Pix' : null;
}

/** Pix do pedido: o código para pagar e, depois, a situação do pagamento ou da devolução. Os textos vêm do servidor. */
export function PixCard({ order, pix, onChange }: { order: Order; pix: Pix; onChange: (o: Order) => void }) {
  const theme = useTheme();
  const { busy, error, run } = useAction();
  const [copied, setCopied] = useState(false);
  const claim = () => run(async () => onChange(await api<Order>(`/orders/${order.id}/paid`, {})));
  if (!pix.code) {
    return (
      <View style={{ gap: 10 }}>
        <Notice title="Pix" text={pix.message} />
        <Notice kind="error" text={error} />
        {pix.can_claim ? <Button label="Eu já tinha pago" kind="quiet" busy={busy} onPress={claim} /> : null}
      </View>
    );
  }
  const code = pix.code;
  return (
    <View style={{ borderWidth: 1.5, borderColor: brand.yellow, borderRadius: 18, padding: 16, gap: 12 }}>
      <View style={{ alignItems: 'center' }}>
        <Text size={13.5} soft>Pague até {clock(pix.expires_at)}</Text>
        <Text size={30} weight="bold">{money(pix.amount)}</Text>
        <Text size={13.5} soft center>para {pix.receiver}. Confira este nome no banco antes de pagar.</Text>
      </View>
      <View accessible accessibilityLabel="Código Pix copia e cola" style={{ backgroundColor: theme.muted, borderRadius: 12, padding: 12 }}>
        <Text size={12.5} selectable numberOfLines={3}>{code}</Text>
      </View>
      <Button label={copied ? 'Código copiado' : 'Copiar código Pix'} icon={copied ? 'check' : undefined} kind={copied ? 'quiet' : 'primary'} onPress={() => run(async () => {
        await setStringAsync(code);
        setCopied(true);
      })} />
      <Text size={13.5} soft>{pix.message}</Text>
      <Notice kind="error" text={error} />
      <Button label="Já paguei" kind={copied ? 'primary' : 'outline'} busy={busy && copied} onPress={claim} />
    </View>
  );
}
