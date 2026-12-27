import { Empty, Loaded, Screen, Text, useLoad, useSession } from '@hunger/shared';
import { useRouter } from 'expo-router';
import { View } from 'react-native';

import { StoreRow } from '@/parts';
import type { StoreSummary } from '@/types';

export default function Favorites() {
  const router = useRouter();
  const { account } = useSession();
  const load = useLoad<StoreSummary[]>(account ? '/favorites' : null);
  return (
    <Screen bottomInset={false} onRefresh={account ? load.refresh : undefined} refreshing={load.refreshing}>
      <Text size={22} weight="bold" accessibilityRole="header">Favoritos</Text>
      {account ? (
        <Loaded load={load}>
          {(list) => (list.length ? <View>{list.map((s) => <StoreRow key={s.slug} store={s} />)}</View> : <Empty icon="heart" title="Nenhum favorito ainda" text="Toque no coração de uma loja para guardar aqui." action="Ver as lojas" onAction={() => router.push('/stores')} />)}
        </Loaded>
      ) : (
        <Empty icon="heart" title="Entre para salvar favoritos" action="Entrar" onAction={() => router.push('/login')} />
      )}
    </Screen>
  );
}
