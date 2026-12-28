import { api, brand, Button, Chip, Empty, Header, Icon, Loaded, Notice, Screen, Text, useAction, useLoad, useTheme } from '@hunger/shared';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, View } from 'react-native';

import type { Reason, Ride } from '@/types';

/** Estrelas para o cliente. Opcional, sem texto, e só a equipe Hunger vê. O nome só vem logo depois da entrega: na lista ele já não aparece. */
export default function RateScreen() {
  const router = useRouter();
  const { ride: id, name } = useLocalSearchParams<{ ride: string; name?: string }>();
  const load = useLoad<Ride[]>('/courier/rides/done');
  const ride = load.data?.find((r) => r.id === id);
  if (ride?.rate) return <Stars ride={ride} name={name} reasons={ride.rate.reasons} />;
  return (
    <Screen header={<Header title="" />}>
      <Loaded load={load}>{() => <Empty icon="star" title="Esta entrega não pode mais ser avaliada" action="Voltar" onAction={() => router.back()} />}</Loaded>
    </Screen>
  );
}

function Stars({ ride, name, reasons }: { ride: Ride; name?: string; reasons: Reason[] }) {
  const theme = useTheme();
  const router = useRouter();
  const { busy, error, run } = useAction();
  const [rating, setRating] = useState(0);
  const [reason, setReason] = useState<string | null>(null);
  const low = rating > 0 && rating <= 2;
  const send = () =>
    run(async () => {
      await api(`/courier/rides/${ride.id}/rate`, { rating, ...(low && reason ? { reason } : {}) });
      router.back();
    });
  return (
    <Screen
      header={<Header title={`Pedido #${ride.number}`} />}
      footer={
        <>
          <Notice kind="error" text={error} />
          <Button label="Enviar" busy={busy} disabled={!rating} onPress={send} />
          <Button label="Agora não" kind="quiet" disabled={busy} onPress={() => router.back()} />
        </>
      }>
      <View style={{ gap: 4 }}>
        <Text size={22} weight="bold" accessibilityRole="header">{name ? `Como foi com ${name}?` : 'Como foi esta entrega?'}</Text>
        <Text soft>Só a equipe Hunger vê a sua resposta.</Text>
      </View>
      <View style={{ flexDirection: 'row', justifyContent: 'center', gap: 6, borderRadius: 16, borderWidth: 1, borderColor: theme.border, backgroundColor: theme.surface, padding: 20 }}>
        {[1, 2, 3, 4, 5].map((n) => (
          <Pressable key={n} accessibilityRole="button" accessibilityLabel={`${n} de 5 estrelas`} accessibilityState={{ selected: rating === n }} onPress={() => setRating(n)} style={{ width: 50, height: 50, alignItems: 'center', justifyContent: 'center' }}>
            <Icon name="star" size={38} fill={n <= rating} color={n <= rating ? brand.yellow : theme.textSoft} />
          </Pressable>
        ))}
      </View>
      {low ? (
        <>
          <Text weight="semibold">O que aconteceu? (opcional)</Text>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
            {reasons.map((r) => <Chip key={r.key} label={r.label} selected={reason === r.key} onPress={() => setReason(reason === r.key ? null : r.key)} />)}
          </View>
        </>
      ) : null}
    </Screen>
  );
}
