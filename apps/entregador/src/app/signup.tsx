import { api, brand, Button, Choice, cpfMask, dateMask, digits, Field, fromIsoDate, Header, Icon, Notice, Screen, Text, Title, toIsoDate, useAction, useSession, useTheme } from '@hunger/shared';
import { File } from 'expo-file-system';
import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';
import { Redirect, useRouter } from 'expo-router';
import { useState } from 'react';
import { Platform, View } from 'react-native';

import { useCourier } from '@/courier';
import type { DocumentKind, Profile } from '@/types';

const VEHICLES = [['moto', 'Moto', 'Precisa de CNH e placa'], ['bicicleta', 'Bicicleta', 'Não precisa de CNH'], ['carro', 'Carro', 'Precisa de CNH e placa']];
const DOCUMENTS: { kind: DocumentKind; label: string; hint: string }[] = [
  { kind: 'selfie', label: 'Foto do rosto', hint: 'Sem capacete, em um lugar claro.' },
  { kind: 'license', label: 'CNH', hint: 'Aberta, com frente e verso visíveis.' },
  { kind: 'vehicle', label: 'Veículo', hint: 'Com a placa aparecendo.' },
];

export default function Signup() {
  const router = useRouter();
  const { account } = useSession();
  const { profile } = useCourier();
  const [step, setStep] = useState<'data' | 'photos'>(profile?.signup.document && profile.status === 'draft' ? 'photos' : 'data');
  if (!account || !profile || !['none', 'draft', 'rejected'].includes(profile.status)) return <Redirect href="/" />;
  return step === 'data' ? <Data profile={profile} onDone={() => setStep('photos')} /> : <Photos profile={profile} onBack={() => setStep('data')} onDone={() => router.replace('/')} />;
}

function Steps({ at }: { at: 1 | 2 }) {
  const theme = useTheme();
  return (
    <View accessible accessibilityLabel={`Etapa ${at} de 2`} style={{ flexDirection: 'row', gap: 8 }}>
      {[1, 2].map((n) => <View key={n} style={{ flex: 1, height: 5, borderRadius: 3, backgroundColor: n <= at ? brand.yellow : theme.muted }} />)}
    </View>
  );
}

function Data({ profile, onDone }: { profile: Profile; onDone: () => void }) {
  const { setProfile } = useCourier();
  const { busy, error, run } = useAction();
  const s = profile.signup;
  const [form, setForm] = useState({
    vehicle: s.vehicle, city: s.city ?? (profile.cities.length === 1 ? profile.cities[0] : ''), document: cpfMask(s.document ?? ''), birth: fromIsoDate(s.birth_date), plate: s.plate ?? '',
    license_number: s.license_number ?? '', expires: fromIsoDate(s.license_expires_on), pix_key: s.pix_key ?? '',
  });
  const set = (change: Partial<typeof form>) => setForm((f) => ({ ...f, ...change }));
  const motor = form.vehicle !== 'bicicleta';
  const save = () => run(async () => {
    const { birth, expires, ...rest } = form;
    setProfile(await api<Profile>('/courier/signup', { ...rest, plate: rest.plate.toUpperCase(), birth_date: toIsoDate(birth), license_expires_on: toIsoDate(expires) }));
    onDone();
  });
  return (
    <Screen header={<Header title="Sua inscrição" />} footer={<><Notice kind="error" text={error} /><Button label="Continuar" icon="arrow" busy={busy} onPress={save} /></>}>
      <Steps at={1} />
      {profile.status === 'rejected' && profile.note ? <Notice text={`A equipe pediu um ajuste: ${profile.note}`} /> : null}
      <Title>Como você vai entregar?</Title>
      <View style={{ gap: 10 }}>{VEHICLES.map(([key, label, detail]) => <Choice key={key} label={label} detail={detail} selected={form.vehicle === key} onPress={() => set({ vehicle: key })} />)}</View>
      <Title>Em qual cidade?</Title>
      <View style={{ gap: 10 }}>
        {profile.cities.map((city) => <Choice key={city} icon="pin" label={city} selected={form.city === city} onPress={() => set({ city })} />)}
        {!profile.cities.length ? <Text soft>O Hunger ainda não tem loja ativa em nenhuma cidade.</Text> : null}
      </View>
      <Title>Seus dados</Title>
      <Field label="CPF" value={form.document} onChangeText={(v) => set({ document: cpfMask(v) })} keyboardType="number-pad" />
      <Field label="Data de nascimento" placeholder="DD/MM/AAAA" value={form.birth} onChangeText={(v) => set({ birth: dateMask(v) })} keyboardType="number-pad" />
      {motor ? (
        <>
          <Field label="Placa" placeholder="ABC1D23" value={form.plate} onChangeText={(v) => set({ plate: v })} onBlur={() => setForm((f) => ({ ...f, plate: f.plate.toUpperCase() }))} autoCapitalize="characters" autoCorrect={false} maxLength={8} />
          <Field label="Número de registro da CNH" hint="São 11 dígitos." value={form.license_number} onChangeText={(v) => set({ license_number: digits(v).slice(0, 11) })} keyboardType="number-pad" />
          <Field label="Validade da CNH" placeholder="DD/MM/AAAA" value={form.expires} onChangeText={(v) => set({ expires: dateMask(v) })} keyboardType="number-pad" />
        </>
      ) : null}
      <Field label="Chave Pix para receber (opcional)" value={form.pix_key} onChangeText={(v) => set({ pix_key: v })} autoCapitalize="none" autoCorrect={false} maxLength={120} />
    </Screen>
  );
}

/** Reduz a foto no aparelho: envia rápido mesmo com internet fraca. */
async function prepare(asset: ImagePicker.ImagePickerAsset): Promise<FormData> {
  const context = ImageManipulator.manipulate(asset.uri);
  if (Math.max(asset.width, asset.height) > 1600) context.resize(asset.width >= asset.height ? { width: 1600 } : { height: 1600 });
  const { uri } = await (await context.renderAsync()).saveAsync({ compress: 0.8, format: SaveFormat.JPEG });
  const form = new FormData();
  // O fetch do Expo não aceita o antigo { uri, name, type }: precisa do arquivo.
  form.append('file', Platform.OS === 'web' ? await (await fetch(uri)).blob() : (new File(uri) as unknown as Blob), 'foto.jpg');
  return form;
}

function Photos({ profile, onBack, onDone }: { profile: Profile; onBack: () => void; onDone: () => void }) {
  const theme = useTheme();
  const { setProfile } = useCourier();
  const { busy, error, run, setError } = useAction();
  const [sending, setSending] = useState<DocumentKind | null>(null);
  const [sent, setSent] = useState<Partial<Record<DocumentKind, boolean>>>({});
  const needed = DOCUMENTS.filter((d) => d.kind === 'selfie' || profile.signup.vehicle !== 'bicicleta');

  const pick = async (kind: DocumentKind, camera: boolean) => {
    setError(null);
    if (camera && !(await ImagePicker.requestCameraPermissionsAsync()).granted) return setError('Sem acesso à câmera. Libere nas configurações do celular ou escolha da galeria.');
    const options: ImagePicker.ImagePickerOptions = { mediaTypes: ['images'], quality: 1 };
    const result = await (camera ? ImagePicker.launchCameraAsync({ ...options, cameraType: kind === 'selfie' ? ImagePicker.CameraType.front : ImagePicker.CameraType.back }) : ImagePicker.launchImageLibraryAsync(options));
    const asset = result.assets?.[0];
    if (!asset) return;
    setSending(kind);
    await run(async () => {
      setProfile(await api<Profile>(`/courier/documents/${kind}`, await prepare(asset)));
      setSent((p) => ({ ...p, [kind]: true }));
    });
    setSending(null);
  };

  return (
    <Screen
      header={<Header title="Suas fotos" onBack={onBack} />}
      footer={<><Notice kind="error" text={error} /><Button label="Enviar para análise" busy={busy && !sending} disabled={!!sending || profile.missing.length > 0} onPress={() => run(async () => (setProfile(await api<Profile>('/courier/submit', {})), onDone()))} /></>}>
      <Steps at={2} />
      {profile.status === 'rejected' && profile.note ? <Notice text={`A equipe pediu um ajuste: ${profile.note}`} /> : null}
      <Text soft>Só a equipe do Hunger vê estas fotos.</Text>
      {needed.map(({ kind, label, hint }) => {
        const done = profile.documents.includes(kind);
        return (
          <View key={kind} style={{ backgroundColor: theme.surface, borderRadius: 18, borderWidth: 1, borderColor: done ? brand.yellow : theme.border, padding: 15, gap: 12 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
              <View style={{ width: 36, height: 36, borderRadius: 18, alignItems: 'center', justifyContent: 'center', backgroundColor: done ? brand.yellow : theme.muted }}><Icon name={done ? 'check' : 'plus'} size={20} color={done ? brand.graphite : theme.text} /></View>
              <View style={{ flex: 1 }}>
                <Text size={15} weight="semibold">{label}</Text>
                <Text size={13} soft>{sent[kind] ? 'Foto enviada.' : done ? 'Já enviada. Pode trocar se quiser.' : hint}</Text>
              </View>
            </View>
            <View style={{ flexDirection: 'row', gap: 10 }}>
              <Button label={done ? 'Tirar outra' : 'Tirar foto'} kind={done ? 'quiet' : 'primary'} busy={sending === kind} disabled={!!sending} onPress={() => pick(kind, true)} style={{ flex: 1 }} />
              <Button label="Galeria" kind="quiet" disabled={!!sending} onPress={() => pick(kind, false)} style={{ flex: 1 }} />
            </View>
          </View>
        );
      })}
    </Screen>
  );
}
