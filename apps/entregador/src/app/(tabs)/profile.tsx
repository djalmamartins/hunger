import { baseUrl, Button, phoneMask, Row, Screen, Text, useConfirm, useSession } from '@hunger/shared';
import Constants from 'expo-constants';
import { useRouter } from 'expo-router';
import { Linking, View } from 'react-native';

import { useCourier } from '@/courier';
import { useDesk } from '@/desk';
import { MoreRides } from '@/more-rides';

const STATUS = { none: 'Sem inscrição', draft: 'Sem inscrição', pending: 'Em análise', approved: 'Aprovado', rejected: 'Precisa de ajuste', blocked: 'Pausado' };
const VEHICLE: Record<string, string> = { moto: 'Moto', bicicleta: 'Bicicleta', carro: 'Carro' };

export default function Profile() {
  const router = useRouter();
  const confirm = useConfirm();
  const { account, signOut } = useSession();
  const { profile } = useCourier();
  const { desk } = useDesk();
  const leave = async () => {
    if (desk?.mine.length && !(await confirm({ title: 'Sair com entrega em andamento?', text: 'A entrega continua com você. Entre de novo para concluir.', confirm: 'Sair mesmo assim', danger: true }))) return;
    signOut();
  };
  if (!account || !profile) return null;
  const s = profile.signup;
  return (
    <Screen bottomInset={false}>
      <Text size={22} weight="bold" accessibilityRole="header">Perfil</Text>
      <View>
        <Row label="Nome" value={account.name} />
        <Row label="E-mail" value={account.email} />
        {account.phone ? <Row label="Celular" value={phoneMask(account.phone)} /> : null}
        {profile.teams.length ? <Row label="Equipe" value={profile.teams.map((t) => t.name).join(', ')} /> : null}
        <Row label="Cidade" value={s.city ?? 'Não informada'} />
        {s.document ? <Row label="Veículo" value={[VEHICLE[s.vehicle] ?? s.vehicle, s.plate].filter(Boolean).join(' · ')} /> : null}
        {s.pix_key ? <Row label="Chave Pix" value={s.pix_key} /> : null}
        <Row label="Cadastro no Hunger" value={STATUS[profile.status]} />
      </View>
      {profile.status === 'approved' ? <Text size={13} soft>Para mudar cidade, veículo ou documentos, fale com a equipe do Hunger.</Text> : null}
      <MoreRides />
      <View>
        <Row icon="store" label="Equipe da loja" onPress={() => router.push('/team')} />
        <Row icon="orders" label="Termos de uso" onPress={() => Linking.openURL(`${baseUrl}/termos`)} />
        <Row icon="help" label="Política de privacidade" onPress={() => Linking.openURL(`${baseUrl}/privacidade`)} />
        <Row icon="trash" label="Excluir minha conta" danger onPress={() => router.push('/close-account')} />
      </View>
      <Button label="Sair" kind="quiet" icon="logout" onPress={leave} />
      <Text size={12} soft center>Hunger Entregador {Constants.expoConfig?.version}{'\n'}A voz “Hunger” é gerada por computador.</Text>
    </Screen>
  );
}
