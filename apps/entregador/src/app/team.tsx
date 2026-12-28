import { api, Button, Field, Header, Icon, IconButton, Notice, Photo, Screen, Text, Title, useAction, useConfirm, useSession, useTheme, brand } from '@hunger/shared';
import { Redirect, useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

import { useCourier } from '@/courier';
import { MoreRides } from '@/more-rides';
import type { Profile, Team } from '@/types';

/** ABCD-EFGH enquanto digita, sem depender de a pessoa pôr o traço. */
const codeMask = (value: string) => value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 8).replace(/^(.{4})(.+)/, '$1-$2');

/** Equipe da loja: entra com o código que a loja passou e sai quando quiser. */
export default function TeamScreen() {
  const theme = useTheme();
  const router = useRouter();
  const confirm = useConfirm();
  const { account } = useSession();
  const { profile, setProfile } = useCourier();
  const { busy, error, run } = useAction();
  const [code, setCode] = useState('');
  const [joined, setJoined] = useState<string | null>(null);
  const [left, setLeft] = useState<string | null>(null);
  if (!account || !profile) return <Redirect href="/" />;

  const join = () => run(async () => {
    const result = await api<{ store: string; profile: Profile }>('/courier/teams', { code });
    setProfile(result.profile);
    setJoined(result.store);
    setLeft(null);
    setCode('');
  });
  const leave = async (team: Team) => {
    if (!(await confirm({ title: `Sair da equipe de ${team.name}?`, text: 'Você para de receber os pedidos desta loja. Para voltar, ela precisa mandar outro código.', confirm: 'Sair da equipe', danger: true }))) return;
    run(async () => {
      setProfile(await api<Profile>(`/courier/teams/${team.id}/leave`, {}));
      setJoined(null);
      setLeft(team.name);
    });
  };
  return (
    <Screen header={<Header title="Equipe da loja" />} footer={<><Notice kind="error" text={error} />{joined ? <Button label="Ver pedidos" icon="moto" onPress={() => router.dismissTo('/')} /> : <Button label="Entrar na equipe" busy={busy} disabled={code.length !== 9} onPress={join} />}</>}>
      {joined ? <Notice text={`Pronto! Você está na equipe de ${joined}. Fique disponível para receber os pedidos dela.`} /> : (
        <>
          <Notice text={left ? `Você saiu da equipe de ${left}.` : null} />
          <Title>Você entrega para uma loja?</Title>
          <Text soft>Peça o código para a loja. Com ele, os pedidos dela chegam aqui, com o caminho e a confirmação da entrega. É grátis.</Text>
          <Field label="Código da loja" placeholder="ABCD-EFGH" value={code} onChangeText={(v) => setCode(codeMask(v))} autoCapitalize="characters" autoCorrect={false} autoComplete="off" maxLength={9} />
        </>
      )}
      {profile.teams.map((team) => (
        <View key={team.id} style={{ flexDirection: 'row', gap: 12, alignItems: 'center', backgroundColor: theme.surface, borderRadius: 16, padding: 12 }}>
          {team.logo ? <Photo url={team.logo} size={46} /> : <Icon name="store" size={26} color={brand.yellow} />}
          <View style={{ flex: 1 }}>
            <Text weight="semibold">{team.name}</Text>
            {team.city ? <Text size={12.5} soft>{team.city}</Text> : null}
          </View>
          <IconButton name="logout" label={`Sair da equipe de ${team.name}`} color={theme.text} background={theme.muted} onPress={() => leave(team)} />
        </View>
      ))}
      <MoreRides />
    </Screen>
  );
}
