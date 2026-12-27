import { CloseAccountScreen } from '@hunger/shared';
import { useRouter } from 'expo-router';

import { useCart } from '@/cart';

export default function CloseAccount() {
  const router = useRouter();
  const { clear } = useCart();
  return <CloseAccountScreen onDone={() => (clear(), router.dismissAll(), router.replace('/'))} />;
}
