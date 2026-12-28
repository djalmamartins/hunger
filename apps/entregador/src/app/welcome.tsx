import { Button, Icon, Logo, Text, useSession, brand, type IconName } from '@hunger/shared';
import { Image } from 'expo-image';
import { Redirect, useRouter } from 'expo-router';
import { ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

const POINTS: [IconName, string][] = [['clock', 'Você escolhe quando ficar disponível'], ['wallet', 'O valor da corrida aparece antes de aceitar'], ['pin', 'Corridas de lojas da sua cidade'], ['store', 'Já entrega para uma loja? Use de graça com o código dela']];

export default function Welcome() {
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { account } = useSession();
  if (account) return <Redirect href="/" />;
  return (
    <ScrollView contentContainerStyle={{ flexGrow: 1, paddingTop: insets.top + 32, paddingBottom: insets.bottom + 20, paddingHorizontal: 22, gap: 24, alignItems: 'center' }}>
      <Logo width={170} />
      <Text size={20} weight="semibold" center accessibilityRole="header">Entregas que conectam.</Text>
      <Image source={require('../../assets/entregador.webp')} style={{ width: 210, height: 210, borderRadius: 105 }} contentFit="cover" />
      <View style={{ gap: 16, alignSelf: 'stretch', flex: 1, justifyContent: 'center' }}>
        {POINTS.map(([icon, text]) => (
          <View key={icon} style={{ flexDirection: 'row', gap: 14, alignItems: 'center' }}>
            <Icon name={icon} size={24} color={brand.yellow} />
            <Text style={{ flex: 1 }}>{text}</Text>
          </View>
        ))}
      </View>
      <View style={{ alignSelf: 'stretch', gap: 10 }}>
        <Button label="Quero entregar" onPress={() => router.push('/register')} />
        <Button label="Já tenho conta" kind="outline" onPress={() => router.push('/login')} />
      </View>
    </ScrollView>
  );
}
