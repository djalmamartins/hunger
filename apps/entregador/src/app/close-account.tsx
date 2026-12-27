import { CloseAccountScreen } from '@hunger/shared';
import { useRouter } from 'expo-router';

export default function CloseAccount() {
  const router = useRouter();
  return <CloseAccountScreen onDone={() => router.replace('/welcome')} />;
}
