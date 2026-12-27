import { Chip, Empty, Field, Header, Loaded, Screen, useLoad } from '@hunger/shared';
import { useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { ScrollView, View } from 'react-native';

import { CartBar, StoreRow } from '@/parts';
import type { Cuisine, StoreSummary } from '@/types';

export default function Stores() {
  const params = useLocalSearchParams<{ cuisine?: string }>();
  const [cuisine, setCuisine] = useState(params.cuisine ?? '');
  const [text, setText] = useState('');
  const [query, setQuery] = useState('');
  useEffect(() => {
    const timer = setTimeout(() => setQuery(text.trim()), 350);
    return () => clearTimeout(timer);
  }, [text]);
  const cuisines = useLoad<Cuisine[]>('/cuisines');
  const stores = useLoad<StoreSummary[]>(`/stores?q=${encodeURIComponent(query)}&cuisine=${encodeURIComponent(cuisine)}`);
  return (
    <View style={{ flex: 1 }}>
      <Screen header={<Header title="Lojas" />} onRefresh={stores.refresh} refreshing={stores.refreshing}>
        <Field label="Buscar" placeholder="Prato, loja ou categoria" value={text} onChangeText={setText} autoFocus={!params.cuisine} returnKeyType="search" autoCorrect={false} />
        <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginHorizontal: -18 }} contentContainerStyle={{ gap: 8, paddingHorizontal: 18 }}>
          <Chip label="Tudo" selected={!cuisine} onPress={() => setCuisine('')} />
          {(cuisines.data ?? []).map((c) => <Chip key={c.slug} label={c.name} selected={cuisine === c.slug} onPress={() => setCuisine(c.slug)} />)}
        </ScrollView>
        <Loaded load={stores}>
          {(list) => (list.length ? <View>{list.map((s) => <StoreRow key={s.slug} store={s} />)}</View> : <Empty icon="search" title="Nada encontrado" text="Tente outro nome ou outra categoria." />)}
        </Loaded>
      </Screen>
      <CartBar />
    </View>
  );
}
