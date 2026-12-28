import { api, brand, Button, Empty, firstName, Header, money, Notice, Screen, Text, Title, useAction, useConfirm, useDial, useSession, useTheme } from '@hunger/shared';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, View } from 'react-native';

import { DeliverSheet } from '@/deliver-sheet';
import { useDesk } from '@/desk';
import { goodsText, SupportButton, useCallCustomer } from '@/issue';
import { delivered } from '@/ride-card';
import type { Issue, Result, Ride } from '@/types';

type Send = (action: string, body?: object) => Promise<void>;
type Part = { ride: Ride; send: Send; busy: boolean; error: string | null; run: (work: () => Promise<unknown>) => Promise<void> };

/** Problema na porta do cliente, do motivo até o fim. A etapa vem do servidor: fechar e abrir de novo cai no mesmo lugar. */
export default function ProblemScreen() {
  const router = useRouter();
  const { ride: id } = useLocalSearchParams<{ ride: string }>();
  const { desk, reload } = useDesk();
  const { busy, error, run } = useAction();
  /** Sem nada para devolver, a entrega encerrada sai das listas: o resultado vem na resposta. */
  const [ended, setEnded] = useState<Ride | null>(null);
  /** O servidor encerra na hora e não guarda o aviso de segurança. */
  const [unsafe, setUnsafe] = useState(false);
  const [delivering, setDelivering] = useState(false);
  const ride = desk?.mine.find((r) => r.id === id) ?? desk?.closed?.find((r) => r.id === id) ?? ended;

  const send: Send = async (action, body = {}) => {
    const { ride: next } = await api<{ ride: Ride | null }>(`/courier/rides/${id}/${action}`, body);
    if (next?.result?.goods === null) setEnded(next);
    await reload();
  };
  const part = { send, busy, error, run };
  if (!desk) return <Screen header={<Header title="" />}><ActivityIndicator color={brand.yellow} style={{ marginTop: 80 }} /></Screen>;
  if (!ride) return <Screen header={<Header title="" />}><Empty icon="check" title="Nada para resolver aqui" text="Esta entrega já foi finalizada." action="Ver as corridas" onAction={() => router.dismissTo('/')} /></Screen>;
  return (
    <>
      {ride.result ? <Closed ride={ride} unsafe={unsafe} result={ride.result} {...part} /> : ride.issue ? <Open ride={ride} issue={ride.issue} onDeliver={() => setDelivering(true)} {...part} /> : <Reasons ride={ride} onLeave={() => setUnsafe(true)} {...part} />}
      {delivering ? (
        <DeliverSheet ride={ride} open onClose={() => router.back()} onDone={async () => {
          setDelivering(false);
          router.replace(delivered(ride));
        }} />
      ) : null}
    </>
  );
}

function Reasons({ ride, onLeave, send, busy, error, run }: Part & { onLeave: () => void }) {
  const theme = useTheme();
  const confirm = useConfirm();
  const reasons = ride.issue_reasons ?? [];
  const danger = reasons.filter((r) => r.danger);
  const leave = async (reason: string) => {
    if (await confirm({ title: 'Encerrar a entrega e sair daqui?', text: 'A entrega termina agora e a equipe Hunger fica sabendo. Se houver perigo, saia primeiro. Em emergência, ligue 190.', confirm: 'Encerrar e sair', danger: true })) {
      run(async () => {
        onLeave();
        await send('issue', { reason });
      });
    }
  };
  return (
    <Screen
      header={<Header title="" />}
      footer={
        <>
          <Notice kind="error" text={error} />
          {danger.map((r) => <Button key={r.key} label={r.label} kind="danger" busy={busy} onPress={() => leave(r.key)} />)}
        </>
      }>
      <View>
        <Text size={22} weight="bold" accessibilityRole="header">O que aconteceu?</Text>
        <Text soft>#{ride.number} · {ride.customer.name}</Text>
      </View>
      {reasons.filter((r) => !r.danger).map((r) => (
        <Pressable key={r.key} accessibilityRole="button" accessibilityState={{ disabled: busy }} disabled={busy} onPress={() => run(() => send('issue', { reason: r.key }))} style={({ pressed }) => ({ minHeight: 56, justifyContent: 'center', borderRadius: 14, borderWidth: 1, borderColor: theme.border, backgroundColor: theme.surface, paddingHorizontal: 16, paddingVertical: 12, opacity: busy || pressed ? 0.6 : 1 })}>
          <Text size={15} weight="medium">{r.label}</Text>
        </Pressable>
      ))}
      {!reasons.length ? <Empty icon="clock" title="Ainda não dá para relatar um problema" text="Esta opção aparece depois que você retira o pedido." /> : null}
    </Screen>
  );
}

const two = (n: number) => String(n).padStart(2, '0');

/** Segundos até a hora marcada pelo servidor. */
function useLeft(until: string | null): number {
  const [now, setNow] = useState(Date.now);
  useEffect(() => {
    if (!until) return;
    const timer = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(timer);
  }, [until]);
  return until ? Math.max(0, Math.ceil((Date.parse(until) - now) / 1000)) : 0;
}

function Open({ ride, issue, onDeliver, send, busy, error, run }: Part & { issue: Issue; onDeliver: () => void }) {
  const theme = useTheme();
  const confirm = useConfirm();
  const { reload } = useDesk();
  const dial = useDial();
  const callCustomer = useCallCustomer();
  const name = firstName(ride.customer.name);
  const left = useLeft(issue.wait_until);
  const over = !!issue.wait_until && left === 0;
  // Quem libera o encerramento é o servidor: pergunta assim que o tempo acaba.
  useEffect(() => {
    if (over) reload();
  }, [over, reload]);
  const minutes = issue.wait_until ? Math.round((Date.parse(issue.wait_until) - Date.parse(issue.opened_at)) / 60_000) : 0;
  const missing = Math.max(0, issue.calls_needed - issue.calls);

  const call = () => run(() => callCustomer(ride));
  const resolve = () =>
    run(async () => {
      await send('resolve');
      onDeliver();
    });
  const close = async () => {
    if (await confirm({ title: 'Encerrar esta entrega?', text: `O pedido fica como não entregue. Depois disso, não receba nada de ${name}.`, confirm: 'Encerrar', cancel: 'Esperar mais', danger: true })) run(() => send('close'));
  };
  const step = (label: string, value: string) => (
    <View key={label} style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 12 }}>
      <Text size={14.5}>{label}</Text>
      <Text size={14.5} weight="semibold">{value}</Text>
    </View>
  );
  const box = { borderRadius: 16, borderWidth: 1, borderColor: theme.border, backgroundColor: theme.surface, padding: 16 } as const;
  return (
    <Screen
      header={<Header title={`Pedido #${ride.number}`} />}
      footer={
        <>
          <Notice kind="error" text={error} />
          {issue.can_close ? <Button label="Encerrar a entrega" busy={busy} onPress={close} /> : null}
          {issue.waits_team && ride.store.phone ? <Button label="Ligar para a loja" icon="phone" onPress={() => dial(ride.store.phone!)} /> : null}
          {ride.customer.phone ? <Button label={issue.calls ? 'Ligar de novo' : `Ligar para ${name}`} icon="phone" kind={issue.can_close || !missing ? 'quiet' : 'primary'} disabled={busy} onPress={call} /> : null}
          {issue.waits_team ? <SupportButton /> : null}
          <Button label={issue.wait_until ? `${name} apareceu` : 'Deu certo, vou entregar'} kind="quiet" disabled={busy} onPress={resolve} />
        </>
      }>
      <View style={{ gap: 4 }}>
        <Text size={22} weight="bold" accessibilityRole="header">{issue.message ? `Avisamos ${name}` : issue.label}</Text>
        {issue.message ? <Text soft>“{issue.message}”</Text> : null}
      </View>
      {issue.customer_coming_at ? <Notice title={`${name} está indo`} text="A resposta chegou pelo aplicativo. Espere mais um pouco." /> : null}
      {issue.wait_until ? (
        <View accessible accessibilityLabel={over ? 'O tempo de espera acabou' : `Faltam ${Math.ceil(left / 60)} minutos de ${minutes}`} style={[box, { alignItems: 'center', gap: 2 }]}>
          <Text soft>{over ? 'O tempo de espera acabou' : 'Tempo que falta'}</Text>
          <Text size={46} weight="bold" color={brand.yellow} style={{ fontVariant: ['tabular-nums'] }} maxFontSizeMultiplier={1.2}>{two(Math.floor(left / 60))}:{two(left % 60)}</Text>
          <Text soft>de {minutes} minutos</Text>
        </View>
      ) : null}
      {issue.waits_team ? <Notice title="A loja ou a equipe Hunger vai resolver" text="A resposta aparece nesta tela. Fique com o pedido até lá." /> : null}
      {issue.wait_until || issue.calls_needed ? (
        <View style={[box, { gap: 10 }]}>
          {step('Você está no endereço', ride.arrived_at ? 'Feito' : 'Falta')}
          {step('Mensagem enviada', issue.message ? 'Feito' : 'Falta')}
          {issue.calls_needed ? step('Ligações', missing ? `${issue.calls} de ${issue.calls_needed}` : 'Feito') : null}
        </View>
      ) : null}
      {over && !issue.can_close && missing ? <Text weight="medium">{missing === 1 ? 'Falta uma ligação' : `Faltam ${missing} ligações`} para poder encerrar.</Text> : null}
      <Text soft>{issue.hint}</Text>
    </Screen>
  );
}

function Closed({ ride, unsafe, result, busy, error, run }: Part & { unsafe: boolean; result: Result }) {
  const theme = useTheme();
  const router = useRouter();
  const { account } = useSession();
  const { reload } = useDesk();
  const goods = goodsText(ride.store.name, result);
  const home = () => router.dismissTo('/');
  return (
    <Screen
      header={<Header title={`Pedido #${ride.number}`} onBack={home} />}
      footer={
        <>
          <Notice kind="error" text={error} />
          {result.goods === 'return' ? <Button label="Ver caminho até a loja" icon="map" onPress={() => router.dismissTo({ pathname: '/navigate', params: { ride: ride.id } })} /> : null}
          <SupportButton />
          {result.goods === 'discard' ? (
            <Button label="Entendi" busy={busy} onPress={() => run(async () => {
              await api(`/courier/rides/${ride.id}/dismiss`, {});
              home();
              reload();
            })} />
          ) : (
            <Button label="Ver as corridas" kind="quiet" onPress={home} />
          )}
        </>
      }>
      {unsafe ? <Notice kind="error" title="Saia do local agora" text="Em emergência, ligue 190. A equipe Hunger vai ligar para você." /> : null}
      <View style={{ gap: 4 }}>
        <Text size={22} weight="bold" accessibilityRole="header">{unsafe ? 'Entrega encerrada' : `Tudo certo, ${firstName(account?.name ?? '')}`}</Text>
        <Text soft>Entrega não concluída: {result.label}.{result.earning ? ' Isso não conta contra você.' : ''}</Text>
      </View>
      {result.earning === null ? null : (
        <View style={{ borderRadius: 16, borderWidth: 1, borderColor: theme.border, backgroundColor: theme.surface, padding: 16 }}>
          <Text soft>Você ganha</Text>
          <Text size={30} weight="bold">{money(result.earning)}</Text>
          {result.earning === ride.earning ? <Text soft>Taxa de entrega inteira</Text> : null}
        </View>
      )}
      {goods ? <Notice {...goods} /> : null}
      <View style={{ borderRadius: 16, borderWidth: 1, borderColor: theme.border, backgroundColor: theme.surface, padding: 16 }}>
        <Title style={{ fontSize: 15 }}>Não receba nada do cliente</Title>
        <Text soft>O pagamento deste pedido foi cancelado.</Text>
      </View>
    </Screen>
  );
}
