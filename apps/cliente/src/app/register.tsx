import { RegisterScreen } from '@hunger/shared';
import { useRouter } from 'expo-router';

export default function Register() {
  const router = useRouter();
  return <RegisterScreen intro="Leva um minuto e serve também no site." onDone={() => (router.canGoBack() ? router.back() : router.replace('/'))} />;
}
