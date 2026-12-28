import { brand, Button, dayAndTime, Icon, Logo, Notice, Row, Screen, Text, useSession, type IconName } from '@hunger/shared';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

import { useCourier } from './courier';
import type { CourierStatus, Profile } from './types';

const CONTENT: Record<Exclude<CourierStatus, 'approved'>, { icon: IconName; title: string; text: string; action?: string }> = {
  none: { icon: 'moto', title: 'Falta a sua inscrição', text: 'Informe seus dados e envie as fotos. A equipe do Hunger analisa e avisa por aqui.', action: 'Começar inscrição' },
  draft: { icon: 'edit', title: 'Sua inscrição está quase pronta', text: 'Continue de onde parou.', action: 'Continuar inscrição' },
  pending: { icon: 'clock', title: 'Inscrição em análise', text: 'Recebemos tudo. Assim que a equipe aprovar, as corridas aparecem nesta tela.' },
  rejected: { icon: 'edit', title: 'Sua inscrição precisa de um ajuste', text: 'Corrija e envie de novo.', action: 'Corrigir inscrição' },
  blocked: { icon: 'pause', title: 'Seu acesso está pausado', text: 'Fale com a equipe do Hunger para entender o motivo.' },
};

export function ApplicationStatus({ profile }: { profile: Profile }) {
  const router = useRouter();
  const { signOut } = useSession();
  const { reload } = useCourier();
  const [refreshing, setRefreshing] = useState(false);
  if (profile.status === 'approved') return null;
  const c = CONTENT[profile.status];
  const refresh = async () => {
    setRefreshing(true);
    await reload();
    setRefreshing(false);
  };
  return (
    <Screen onRefresh={refresh} refreshing={refreshing}>
      <Logo width={120} />
      <View style={{ alignItems: 'center', gap: 10, paddingVertical: 36 }}>
        <View style={{ width: 92, height: 92, borderRadius: 46, backgroundColor: brand.yellow, alignItems: 'center', justifyContent: 'center', marginBottom: 8 }}><Icon name={c.icon} size={42} color={brand.graphite} /></View>
        <Text size={20} weight="bold" center accessibilityRole="header">{c.title}</Text>
        <Text soft center>{c.text}</Text>
        {profile.status === 'pending' && profile.applied_at ? <Text size={13} soft>Enviada: {dayAndTime(profile.applied_at)}</Text> : null}
      </View>
      {profile.note ? <Notice text={profile.note} /> : null}
      {c.action ? <Button label={c.action} onPress={() => router.push('/signup')} /> : <Button label="Verificar agora" kind="quiet" busy={refreshing} onPress={refresh} />}
      {profile.status === 'blocked' ? null : <Button label="Tenho o código de uma loja" icon="store" kind="quiet" onPress={() => router.push('/team')} />}
      <View style={{ marginTop: 12 }}>
        <Row icon="logout" label="Sair" onPress={signOut} />
        <Row icon="trash" label="Excluir minha conta" danger onPress={() => router.push('/close-account')} />
      </View>
    </Screen>
  );
}
