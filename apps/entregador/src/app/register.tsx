import { RegisterScreen } from '@hunger/shared';
import { useRouter } from 'expo-router';

export default function Register() {
  const router = useRouter();
  return <RegisterScreen intro="Primeiro a sua conta. Depois, os dados e as fotos para a equipe analisar." onDone={() => router.replace('/')} />;
}
