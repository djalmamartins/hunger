import { api, Button, Field, Header, Notice, Screen, useAction, zipMask } from '@hunger/shared';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

import { useAddresses } from '@/addresses';
import type { Address } from '@/types';

export default function NewAddress() {
  const router = useRouter();
  const { current, replace } = useAddresses();
  const { busy, error, run } = useAction();
  const [form, setForm] = useState({ label: '', zipcode: '', street: '', number: '', complement: '', district: '', city: current?.city ?? '', state: current?.state ?? '' });
  const input = (key: keyof typeof form, label: string, props: Partial<Parameters<typeof Field>[0]> = {}) => <Field label={label} value={form[key]} onChangeText={(v) => setForm((f) => ({ ...f, [key]: v }))} {...props} />;
  const save = () =>
    run(async () => {
      const list = await api<Address[]>('/addresses', form);
      replace(list, list[0]?.id);
      router.back();
    });
  const complete = form.street.trim() && form.number.trim() && form.district.trim() && form.city.trim() && form.state.length === 2;
  return (
    <Screen header={<Header title="Novo endereço" />} footer={<><Notice kind="error" text={error} /><Button label="Salvar endereço" busy={busy} disabled={!complete} onPress={save} /></>}>
      {input('label', 'Nome do endereço (opcional)', { placeholder: 'Casa, trabalho...', maxLength: 40 })}
      {input('street', 'Rua', { autoComplete: 'street-address', maxLength: 160 })}
      <View style={{ flexDirection: 'row', gap: 12 }}>
        {input('number', 'Número', { style: { flex: 1 }, maxLength: 20 })}
        {input('complement', 'Complemento', { style: { flex: 1.4 }, maxLength: 80 })}
      </View>
      {input('district', 'Bairro', { hint: 'O bairro define a taxa de entrega de cada loja.', maxLength: 80 })}
      <View style={{ flexDirection: 'row', gap: 12 }}>
        {input('city', 'Cidade', { style: { flex: 3 }, maxLength: 80 })}
        {input('state', 'UF', { style: { flex: 1 }, maxLength: 2, autoCapitalize: 'characters', onChangeText: (v) => setForm((f) => ({ ...f, state: v.replace(/[^a-z]/gi, '').toUpperCase() })) })}
      </View>
      {input('zipcode', 'CEP (opcional)', { keyboardType: 'number-pad', onChangeText: (v) => setForm((f) => ({ ...f, zipcode: zipMask(v) })) })}
    </Screen>
  );
}
