import { allowSearch, api, ApiError, Button, Check, Choice, errorText, Field, findPlace, hasMaps, Header, Notice, PointPicker, Screen, Text, useAction, zipMask, type Point } from '@hunger/shared';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useRef, useState } from 'react';
import { ActivityIndicator, View } from 'react-native';

import { useAddresses } from '@/addresses';
import type { Address, City, Zipcode } from '@/types';

/**
 * Endereço novo ou, com `id`, a edição de um que já existe. Começa pelo CEP, que preenche o resto e diz se a cidade é atendida;
 * a cidade nunca é digitada. Depois dos dados vem o ponto no mapa.
 */
export default function AddressForm() {
  const router = useRouter();
  const { id } = useLocalSearchParams<{ id?: string }>();
  const { list, replace } = useAddresses();
  const { busy, error, run } = useAction();
  const [old] = useState(() => list.find((a) => String(a.id) === id));
  const [form, setForm] = useState({
    label: old?.label ?? '', zipcode: zipMask(old?.zipcode ?? ''), street: old?.street ?? '', number: old?.number ?? '', complement: old?.complement ?? '', district: old?.district ?? '',
    city: old?.city ?? '', state: old?.state ?? '',
  });
  const [atDoor, setAtDoor] = useState(old?.at_door ?? false);
  const [map, setMap] = useState<{ start: Point | null; found: boolean } | null>(null);
  const [point, setPoint] = useState<Point | null>(null);
  const input = (key: keyof typeof form, label: string, props: Partial<Parameters<typeof Field>[0]> = {}) => <Field label={label} value={form[key]} onChangeText={(v) => setForm((f) => ({ ...f, [key]: v }))} {...props} />;

  const [searching, setSearching] = useState(false);
  const [problem, setProblem] = useState<{ text: string; byHand: boolean } | null>(null);
  /** Preenchido só quando a busca de CEP não ajudou: a pessoa escolhe entre as cidades atendidas. */
  const [cities, setCities] = useState<City[] | null>(null);
  const asked = useRef(form.zipcode);

  const changeZipcode = (text: string) => {
    const zipcode = zipMask(text);
    setForm((f) => ({ ...f, zipcode }));
    if (zipcode === asked.current) return;
    asked.current = zipcode;
    setProblem(null);
    setSearching(zipcode.length === 9);
    if (zipcode.length === 9) search(zipcode);
  };
  const search = async (zipcode: string) => {
    try {
      const found = await api<Zipcode>(`/zipcode/${zipcode.replace('-', '')}`);
      // A pessoa pode ter mudado o CEP enquanto a resposta vinha.
      if (asked.current !== zipcode) return;
      setCities(null);
      if (!found.served) {
        setForm((f) => ({ ...f, city: '', state: '' }));
        return setProblem({ text: `O Hunger ainda não chegou em ${found.city}, ${found.state}. Por enquanto, não dá para cadastrar um endereço nesta cidade.`, byHand: false });
      }
      // Outra rua: o número e o complemento de antes não valem mais.
      setForm((f) => ({ ...f, city: found.city, state: found.state, district: found.district, street: found.street, ...(found.street === f.street ? {} : { number: '', complement: '' }) }));
    } catch (e) {
      if (asked.current !== zipcode) return;
      const noService = e instanceof ApiError && e.code === 'zipcode_unavailable';
      setProblem({ text: noService ? 'A busca de CEP não respondeu agora. Tente de novo daqui a pouco ou preencha o endereço você mesmo.' : errorText(e), byHand: true });
    } finally {
      if (asked.current === zipcode) setSearching(false);
    }
  };

  const save = (chosen: Point | null) =>
    run(async () => {
      const next = await api<Address[]>(old ? `/addresses/${old.id}` : '/addresses', { ...form, ...chosen, at_door: atDoor ? '1' : '0' });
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

  const byHand = () =>
    run(async () => {
      const served = await api<City[]>('/cities');
      setCities(served);
      setProblem(null);
      // CEP que não foi conferido pode ser de outra cidade: não é salvo.
      asked.current = '';
      setForm((f) => ({ ...f, zipcode: '' }));
      if (served.length === 1) setForm((f) => ({ ...f, ...served[0] }));
    });

  const open = !!form.city || !!cities;
  // Com CEP pela metade ou recusado, a cidade na tela pode não ser a dele.
  const zipcodeOk = !problem && (form.zipcode === '' || form.zipcode.length === 9);
  const complete = zipcodeOk && form.street.trim() && form.number.trim() && form.district.trim() && form.city;
  return (
    <Screen
      header={<Header title={old ? 'Editar endereço' : 'Novo endereço'} />}
      footer={
        <>
          <Notice kind="error" text={error} />
          {open ? <Button label={hasMaps ? 'Continuar' : 'Salvar endereço'} busy={busy} disabled={!complete || searching} onPress={() => (hasMaps ? goToMap() : save(old?.point ?? null))} /> : null}
        </>
      }>
      {input('zipcode', cities ? 'CEP (opcional)' : 'CEP', { keyboardType: 'number-pad', autoComplete: 'postal-code', autoFocus: !old, onChangeText: changeZipcode, hint: open ? undefined : 'O CEP preenche a rua, o bairro e a cidade.' })}
      {searching ? <ActivityIndicator accessibilityLabel="Procurando o CEP" /> : null}
      {problem ? (
        <>
          <Notice kind="error" text={problem.text} />
          {problem.byHand ? <Button label="Preencher sem o CEP" kind="quiet" busy={busy} onPress={byHand} /> : null}
        </>
      ) : null}
      {open ? (
        <>
          {cities ? (
            <View style={{ gap: 10 }}>
              <Text weight="semibold">Cidades atendidas</Text>
              {cities.map((c) => <Choice key={`${c.city}/${c.state}`} label={`${c.city}, ${c.state}`} selected={form.city === c.city && form.state === c.state} onPress={() => setForm((f) => ({ ...f, ...c }))} />)}
            </View>
          ) : (
            <Text weight="semibold">{form.city}, {form.state}</Text>
          )}
          {input('street', 'Rua', { maxLength: 160 })}
          <View style={{ flexDirection: 'row', gap: 12 }}>
            {input('number', 'Número', { style: { flex: 1 }, maxLength: 20 })}
            {input('complement', 'Complemento', { style: { flex: 1.4 }, maxLength: 80 })}
          </View>
          {input('district', 'Bairro', { hint: 'O bairro define a taxa de entrega de cada loja.', maxLength: 80 })}
          {input('label', 'Nome do endereço (opcional)', { placeholder: 'Casa, trabalho...', maxLength: 40 })}
          <Notice title="Entregamos na portaria ou no portão" text="O entregador não é obrigado a subir. Avisamos quando ele estiver chegando." />
          <Check label="Preciso receber na porta" detail="Para idosos e pessoas com deficiência ou mobilidade reduzida. Sem custo e sem precisar explicar." checked={atDoor} onChange={setAtDoor} />
        </>
      ) : null}
    </Screen>
  );
}
