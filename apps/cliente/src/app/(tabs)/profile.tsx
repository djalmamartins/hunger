import { baseUrl, brand, Button, phoneMask, Row, Screen, Text, useSession } from '@hunger/shared';
import Constants from 'expo-constants';
import { useRouter } from 'expo-router';
import { Linking, View } from 'react-native';

export default function Profile() {
  const router = useRouter();
  const { account, signOut } = useSession();
  return (
    <Screen bottomInset={false}>
      <Text size={22} weight="bold" accessibilityRole="header">Meu perfil</Text>
      {account ? (
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}>
          <View style={{ width: 62, height: 62, borderRadius: 31, backgroundColor: brand.yellow, alignItems: 'center', justifyContent: 'center' }}><Text size={24} weight="bold" color={brand.graphite}>{account.name.slice(0, 1).toUpperCase()}</Text></View>
          <View style={{ flex: 1 }}>
            <Text size={16} weight="semibold">{account.name}</Text>
            <Text size={13} soft>{account.email}</Text>
            {account.phone ? <Text size={13} soft>{phoneMask(account.phone)}</Text> : null}
          </View>
        </View>
      ) : (
        <View style={{ gap: 10 }}>
          <Text soft>Entre para pedir, acompanhar e guardar suas lojas favoritas.</Text>
          <Button label="Entrar" onPress={() => router.push('/login')} />
          <Button label="Criar minha conta" kind="quiet" onPress={() => router.push('/register')} />
        </View>
      )}
      <View>
        {account ? (
          <>
            <Row icon="orders" label="Meus pedidos" onPress={() => router.push('/orders')} />
            <Row icon="pin" label="Endereços" onPress={() => router.push('/addresses')} />
            <Row icon="heart" label="Meus favoritos" onPress={() => router.push('/favorites')} />
          </>
        ) : null}
        <Row icon="ticket" label="Promoções" onPress={() => router.push('/promotions')} />
        <Row icon="orders" label="Termos de uso" onPress={() => Linking.openURL(`${baseUrl}/termos`)} />
        <Row icon="help" label="Política de privacidade" onPress={() => Linking.openURL(`${baseUrl}/privacidade`)} />
        {account ? (
          <>
            <Row icon="logout" label="Sair" onPress={signOut} />
            <Row icon="trash" label="Excluir minha conta" danger onPress={() => router.push('/close-account')} />
          </>
        ) : null}
      </View>
      <Text size={12} soft center>Hunger {Constants.expoConfig?.version}{'\n'}A voz “Hunger” é gerada por computador.</Text>
    </Screen>
  );
}
