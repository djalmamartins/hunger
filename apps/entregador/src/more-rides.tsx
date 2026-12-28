import { api, Button, Check, Notice, Text, Title, useAction, useTheme } from '@hunger/shared';
import { useRouter } from 'expo-router';
import { View } from 'react-native';

import { useCourier } from './courier';
import type { CourierStatus, Profile } from './types';

const INVITE: Record<Exclude<CourierStatus, 'approved' | 'blocked'>, { text: string; action?: string }> = {
  none: { text: 'Faça a sua inscrição no Hunger e receba também corridas de outras lojas da cidade. Você continua na equipe.', action: 'Quero mais corridas' },
  draft: { text: 'Faça a sua inscrição no Hunger e receba também corridas de outras lojas da cidade. Você continua na equipe.', action: 'Quero mais corridas' },
  pending: { text: 'Recebemos a sua inscrição. Quando a equipe do Hunger aprovar, chegam também corridas de outras lojas.' },
  rejected: { text: 'A sua inscrição precisa de um ajuste para você receber corridas de outras lojas.', action: 'Corrigir inscrição' },
};

/** Para quem é da equipe de uma loja: convite para entregar também para as outras ou, já aprovado, a escolha de receber ou não. */
export function MoreRides() {
  const theme = useTheme();
  const router = useRouter();
  const { profile, setProfile } = useCourier();
  const { error, run } = useAction();
  if (!profile?.teams.length || profile.status === 'blocked') return null;
  const box = { backgroundColor: theme.surface, borderWidth: 1, borderColor: theme.border, borderRadius: 18, padding: 15, gap: 12 };
  if (profile.status === 'approved') {
    return (
      <View style={box}>
        <Check label="Receber também corridas de outras lojas" checked={profile.other_stores} onChange={(on) => run(async () => setProfile(await api<Profile>('/courier/other-stores', { on })))} />
        <Text size={12.5} soft>Os pedidos da sua loja vêm primeiro. Com um deles em mãos, não chega corrida de fora.</Text>
        <Notice kind="error" text={error} />
      </View>
    );
  }
  const c = INVITE[profile.status];
  return (
    <View style={box}>
      <Title>Ganhe com outras lojas também</Title>
      <Text soft>{c.text}</Text>
      {c.action ? <Button label={c.action} kind="outline" onPress={() => router.push('/signup')} /> : null}
    </View>
  );
}
