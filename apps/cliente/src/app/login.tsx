import { LoginScreen } from '@hunger/shared';
import { useRouter } from 'expo-router';

export default function Login() {
  const router = useRouter();
  return <LoginScreen onDone={() => (router.canGoBack() ? router.back() : router.replace('/'))} />;
}
