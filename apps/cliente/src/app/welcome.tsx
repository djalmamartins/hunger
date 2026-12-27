import { brand, Button, Icon, Logo, Text, ThemeProvider, type IconName } from '@hunger/shared';
import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

const POINTS: [IconName, string][] = [['store', 'Lojas da\nsua cidade'], ['moto', 'Entrega ou\nretirada'], ['clock', 'Acompanhe\no pedido']];

export default function Welcome() {
  const router = useRouter();
  const insets = useSafeAreaInsets();
  return (
    <ThemeProvider theme="dark">
      <StatusBar style="light" />
      <ScrollView style={{ backgroundColor: brand.graphite }} contentContainerStyle={{ flexGrow: 1, paddingTop: insets.top + 36, paddingBottom: insets.bottom + 20, paddingHorizontal: 22, gap: 22, alignItems: 'center' }}>
        <Logo width={176} />
        <Text size={21} weight="semibold" center>
          Mais do que comida.{'\n'}
          <Text size={21} weight="semibold" color={brand.yellow}>Momentos.</Text>
        </Text>
        <Image source={require('../../assets/burger.webp')} style={{ flex: 1, width: '100%', minHeight: 220, borderRadius: 24 }} contentFit="cover" />
        <View style={{ flexDirection: 'row', alignSelf: 'stretch' }}>
          {POINTS.map(([icon, label]) => (
            <View key={icon} style={{ flex: 1, alignItems: 'center', gap: 6 }}>
              <Icon name={icon} size={26} color={brand.yellow} />
              <Text size={12.5} center>{label}</Text>
            </View>
          ))}
        </View>
        <View style={{ alignSelf: 'stretch', gap: 10 }}>
          <Button label="Criar minha conta" onPress={() => router.replace('/register')} />
          <Button label="Entrar" kind="outline" onPress={() => router.replace('/login')} />
          <Button label="Ver as lojas primeiro" kind="quiet" onPress={() => (router.canGoBack() ? router.back() : router.replace('/'))} style={{ backgroundColor: 'transparent' }} />
        </View>
      </ScrollView>
    </ThemeProvider>
  );
}
