import { allowSearch, api, Button, Field, findPlace, hasMaps, Header, Notice, PointPicker, Screen, Text, useAction, zipMask, type Point } from '@hunger/shared';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

import { useAddresses } from '@/addresses';
import type { Address } from '@/types';

/** Endereço novo ou, com `id`, a edição de um que já existe. Depois dos dados vem o ponto no mapa. */
export default function AddressForm() {
  const router = useRouter();
  const { id } = useLocalSearchParams<{ id?: string }>();
  const { current, list, replace } = useAddresses();
  const { busy, error, run } = useAction();
  const [old] = useState(() => list.find((a) => String(a.id) === id));
  const [form, setForm] = useState({
    label: old?.label ?? '', zipcode: zipMask(old?.zipcode ?? ''), street: old?.street ?? '', number: old?.number ?? '', complement: old?.complement ?? '', district: old?.district ?? '',
    city: (old ?? current)?.city ?? '', state: (old ?? current)?.state ?? '',
  });
  const [map, setMap] = useState<{ start: Point | null; found: boolean } | null>(null);
  const [point, setPoint] = useState<Point | null>(null);
  const input = (key: keyof typeof form, label: string, props: Partial<Parameters<typeof Field>[0]> = {}) => <Field label={label} value={form[key]} onChangeText={(v) => setForm((f) => ({ ...f, [key]: v }))} {...props} />;
  const title = old ? 'Editar endereço' : 'Novo endereço';

  const save = (chosen: Point | null) =>
    run(async () => {
      const next = await api<Address[]>(old ? `/addresses/${old.id}` : '/addresses', { ...form, state: form.state.toUpperCase(), ...chosen });
      replace(next, old ? undefined : next[0]?.id);
      router.back();
    });
  const goToMap = () =>
    run(async () => {
      const same = old?.point && (['street', 'number', 'district', 'city', 'state'] as const).every((k) => old[k].trim().toLowerCase() === form[k].trim().toLowerCase());
      if (!same) await allowSearch();
      const city = `${form.city}, ${form.state}, Brasil`;
      const found = same ? old.point : await findPlace(`${form.street}, ${form.number}, ${form.district}, ${city}`);
      setPoint(found);
      setMap({ start: found ?? (await findPlace(city)), found: !!found });
    });

  if (map) {
    return (
      <Screen
        header={<Header title="Marque no mapa" onBack={() => setMap(null)} />}
        footer={
          <>
            <Notice kind="error" text={error} />
            <Button label={point ? 'Salvar com este ponto' : 'Mova o mapa até o endereço'} busy={busy} disabled={!point} onPress={() => save(point)} />
            <Button label="Salvar sem marcar no mapa" kind="quiet" disabled={busy} onPress={() => save(null)} />
          </>
        }>
        <Text>{map.found ? 'Confira se o pino está na sua porta. Se não estiver, mova o mapa.' : 'Não achei este endereço no mapa. Mova o mapa até o pino ficar na sua porta.'}</Text>
        <PointPicker start={map.start} found={map.found} onChange={setPoint} />
        <Text size={12.5} soft>O entregador usa este ponto para chegar, e você recebe o aviso quando ele estiver perto.</Text>
      </Screen>
    );
  }

  const complete = form.street.trim() && form.number.trim() && form.district.trim() && form.city.trim() && /^[a-z]{2}$/i.test(form.state);
  // A UF só vira maiúscula ao sair do campo: trocar o texto a cada letra atrapalha a digitação no iPhone.
  return (
    <Screen header={<Header title={title} />} footer={<><Notice kind="error" text={error} /><Button label={hasMaps ? 'Continuar' : 'Salvar endereço'} busy={busy} disabled={!complete} onPress={() => (hasMaps ? goToMap() : save(old?.point ?? null))} /></>}>
      {input('label', 'Nome do endereço (opcional)', { placeholder: 'Casa, trabalho...', maxLength: 40 })}
      {input('street', 'Rua', { autoComplete: 'street-address', maxLength: 160 })}
      <View style={{ flexDirection: 'row', gap: 12 }}>
        {input('number', 'Número', { style: { flex: 1 }, maxLength: 20 })}
        {input('complement', 'Complemento', { style: { flex: 1.4 }, maxLength: 80 })}
      </View>
      {input('district', 'Bairro', { hint: 'O bairro define a taxa de entrega de cada loja.', maxLength: 80 })}
      <View style={{ flexDirection: 'row', gap: 12 }}>
        {input('city', 'Cidade', { style: { flex: 3 }, maxLength: 80 })}
        {input('state', 'UF', { style: { flex: 1 }, maxLength: 2, autoCapitalize: 'characters', autoCorrect: false, onBlur: () => setForm((f) => ({ ...f, state: f.state.toUpperCase() })) })}
      </View>
      {input('zipcode', 'CEP (opcional)', { keyboardType: 'number-pad', onChangeText: (v) => setForm((f) => ({ ...f, zipcode: zipMask(v) })) })}
    </Screen>
  );
}
