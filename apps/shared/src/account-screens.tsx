import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking, View } from 'react-native';

import { baseUrl, errorText } from './api';
import { phoneMask } from './format';
import { Logo } from './icon';
import { useSession } from './session';
import { Button, Check, Field, Header, Notice, Screen, Text, Title, useConfirm } from './ui';

function useAction() {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const run = async (work: () => Promise<unknown>) => {
    setBusy(true);
    setError(null);
    try {
      await work();
    } catch (e) {
      setError(errorText(e));
    } finally {
      setBusy(false);
    }
  };
  return { busy, error, run, setError };
}

export { useAction };

/** Entrar, com o código da verificação em duas etapas quando a conta usa. */
export function LoginScreen({ onDone }: { onDone: () => void }) {
  const { signIn, confirmCode } = useSession();
  const router = useRouter();
  const { busy, error, run } = useAction();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [challenge, setChallenge] = useState<string | null>(null);
  const [code, setCode] = useState('');

  const enter = () =>
    run(async () => {
      const next = await signIn(email, password);
      next ? setChallenge(next) : onDone();
    });
  const confirm = () => run(async () => (await confirmCode(challenge!, code), onDone()));

  return (
    <Screen header={<Header title="" />}>
      <View style={{ gap: 6, marginBottom: 8 }}>
        <Logo width={130} />
        <Text size={22} weight="bold" accessibilityRole="header" style={{ marginTop: 18 }}>
          {challenge ? 'Código de verificação' : 'Que bom ver você.'}
        </Text>
        <Text soft>{challenge ? 'Digite o código do seu aplicativo autenticador.' : 'Use a mesma conta do site.'}</Text>
      </View>
      <Notice kind="error" text={error} />
      {challenge ? (
        <>
          <Field label="Código" value={code} onChangeText={setCode} autoComplete="one-time-code" textContentType="oneTimeCode" autoCapitalize="none" autoFocus onSubmitEditing={confirm} />
          <Button label="Confirmar" busy={busy} disabled={!code.trim()} onPress={confirm} />
          <Button label="Entrar com outra conta" kind="quiet" onPress={() => setChallenge(null)} />
        </>
      ) : (
        <>
          <Field label="E-mail" value={email} onChangeText={setEmail} autoComplete="email" textContentType="username" keyboardType="email-address" autoCapitalize="none" autoCorrect={false} />
          <Field label="Senha" value={password} onChangeText={setPassword} autoComplete="current-password" textContentType="password" secureTextEntry onSubmitEditing={enter} />
          <Button label="Entrar" busy={busy} disabled={!email.trim() || !password} onPress={enter} />
          <Button label="Criar minha conta" kind="quiet" onPress={() => router.replace('/register' as never)} />
        </>
      )}
    </Screen>
  );
}

export function RegisterScreen({ intro, onDone }: { intro: string; onDone: () => void }) {
  const { register } = useSession();
  const router = useRouter();
  const { busy, error, run } = useAction();
  const [form, setForm] = useState({ name: '', email: '', phone: '', password: '', terms: false });
  const set = (change: Partial<typeof form>) => setForm((f) => ({ ...f, ...change }));
  const complete = form.name.trim() && form.email.trim() && form.phone && form.password && form.terms;
  return (
    <Screen header={<Header title="" />}>
      <View style={{ gap: 6 }}>
        <Logo width={130} />
        <Text size={22} weight="bold" accessibilityRole="header" style={{ marginTop: 18 }}>
          Criar minha conta
        </Text>
        <Text soft>{intro}</Text>
      </View>
      <Field label="Nome completo" value={form.name} onChangeText={(name) => set({ name })} autoComplete="name" textContentType="name" autoCapitalize="words" />
      <Field label="Celular com DDD" value={form.phone} onChangeText={(v) => set({ phone: phoneMask(v) })} autoComplete="tel" textContentType="telephoneNumber" keyboardType="phone-pad" />
      <Field label="E-mail" value={form.email} onChangeText={(email) => set({ email })} autoComplete="email" textContentType="username" keyboardType="email-address" autoCapitalize="none" autoCorrect={false} />
      <Field label="Senha" hint="Pelo menos 8 caracteres." value={form.password} onChangeText={(password) => set({ password })} autoComplete="new-password" textContentType="newPassword" secureTextEntry />
      <Check label="Li e aceito os termos de uso e a política de privacidade." checked={form.terms} onChange={(terms) => set({ terms })} />
      <View style={{ flexDirection: 'row', gap: 22 }}>
        <LinkText label="Ler os termos" path="/termos" />
        <LinkText label="Ler a política" path="/privacidade" />
      </View>
      <Notice kind="error" text={error} />
      <Button label="Criar conta" busy={busy} disabled={!complete} onPress={() => run(async () => (await register(form), onDone()))} />
      <Button label="Já tenho conta" kind="quiet" onPress={() => router.replace('/login' as never)} />
    </Screen>
  );
}

function LinkText({ label, path }: { label: string; path: string }) {
  return (
    <Text size={13.5} weight="semibold" accessibilityRole="link" onPress={() => Linking.openURL(baseUrl + path)} style={{ textDecorationLine: 'underline', paddingVertical: 8 }}>
      {label}
    </Text>
  );
}

/** Exclusão da conta dentro do aplicativo, exigida pela App Store e pelo Google Play. */
export function CloseAccountScreen({ onDone }: { onDone: () => void }) {
  const { closeAccount } = useSession();
  const confirm = useConfirm();
  const { busy, error, run } = useAction();
  const [password, setPassword] = useState('');
  const close = async () => {
    if (await confirm({ title: 'Excluir a conta para sempre?', text: 'Não dá para desfazer.', confirm: 'Excluir minha conta', danger: true })) run(async () => (await closeAccount(password), onDone()));
  };
  return (
    <Screen header={<Header title="Excluir conta" />}>
      <Title>O que acontece</Title>
      <Text>Seu nome, e-mail, telefone, endereços, favoritos e documentos são apagados agora. Você sai de todos os aparelhos.</Text>
      <Text soft>Os pedidos já feitos continuam no histórico das lojas, sem o seu nome, telefone ou endereço.</Text>
      <Field label="Digite sua senha para confirmar" value={password} onChangeText={setPassword} secureTextEntry autoComplete="current-password" textContentType="password" />
      <Notice kind="error" text={error} />
      <Button label="Excluir minha conta" kind="danger" busy={busy} disabled={!password} onPress={close} />
    </Screen>
  );
}
