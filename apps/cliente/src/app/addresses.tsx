import { api, Button, Choice, Empty, errorText, Header, IconButton, Notice, Screen, useConfirm } from '@hunger/shared';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

import { useAddresses } from '@/addresses';
import type { Address } from '@/types';

export default function Addresses() {
  const router = useRouter();
  const confirm = useConfirm();
  const { list, current, select, replace } = useAddresses();
  const [error, setError] = useState<string | null>(null);
  const remove = async (a: Address) => {
    if (!(await confirm({ title: 'Apagar este endereço?', text: `${a.street}, ${a.number}`, confirm: 'Apagar', danger: true }))) return;
    try {
      replace(await api<Address[]>(`/addresses/${a.id}/remove`, {}));
      setError(null);
    } catch (e) {
      setError(errorText(e));
    }
  };
  return (
    <Screen header={<Header title="Endereços" />} footer={<Button label="Novo endereço" icon="plus" onPress={() => router.push('/address-new')} />}>
      <Notice kind="error" text={error} />
      {list.map((a) => (
        <View key={a.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 4 }}>
          <View style={{ flex: 1 }}>
            <Choice icon="pin" label={a.label} detail={`${[a.street, a.number, a.complement].filter(Boolean).join(', ')}\n${a.district} – ${a.city}/${a.state}${a.at_door ? '\nReceber na porta' : ''}`} selected={current?.id === a.id} onPress={() => (select(a.id), router.back())} />
          </View>
          <IconButton name="edit" label={`Editar ${a.label}`} onPress={() => router.push({ pathname: '/address-new', params: { id: String(a.id) } })} />
          <IconButton name="trash" label={`Apagar ${a.label}`} onPress={() => remove(a)} />
        </View>
      ))}
      {!list.length ? <Empty icon="pin" title="Nenhum endereço salvo" text="Adicione onde você quer receber os pedidos." /> : null}
    </Screen>
  );
}
