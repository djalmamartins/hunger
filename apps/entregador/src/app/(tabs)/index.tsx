import { api, brand, Button, Empty, errorText, Icon, Loaded, Logo, money, Notice, Photo, plural, Screen, Text, useLoad, useSession, useTheme, dayAndTime, type IconName } from '@hunger/shared';
import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, View } from 'react-native';

import { roams, useCourier } from '@/courier';
import { useDesk } from '@/desk';
import { MoreRides } from '@/more-rides';
import { ClosedCard, earned } from '@/issue';
import { RideCard } from '@/ride-card';
import { SharingCard } from '@/sharing';
import type { Ride } from '@/types';

type Tab = 'new' | 'route' | 'done';

export default function Rides() {
  const { account } = useSession();
  const { desk, failed, reload } = useDesk();
  const { profile } = useCourier();
  const [tab, setTab] = useState<Tab>('new');
  const [message, setMessage] = useState<string | null>(null);
  const [accepted, setAccepted] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const refresh = async () => {
    setRefreshing(true);
    await reload();
    setRefreshing(false);
  };
  // Acabaram as entregas: a tela principal volta para as corridas novas.
  const closed = desk?.closed ?? [];
  const riding = !!desk?.mine.length || !!closed.length;
  useEffect(() => {
    if (!riding) setTab((t) => (t === 'route' ? 'new' : t));
  }, [riding]);
  const moved = (status: string) => {
    setAccepted(status === 'ready');
    setMessage(null);
    if (status === 'ready') setTab('route');
  };
  if (!desk) return <Screen bottomInset={false}>{failed ? <Empty icon="refresh" title="Sem conexão com o Hunger" text="Tentando de novo." /> : <ActivityIndicator size="large" color={brand.yellow} style={{ marginTop: 120 }} />}</Screen>;
  const e = desk.earnings;
  const partner = profile?.status === 'approved';
  const waiting = accepted ? desk.mine.filter((r) => r.status === 'ready') : [];
  return (
    <Screen bottomInset={false} onRefresh={refresh} refreshing={refreshing}>
      <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
        <View><Logo width={112} /><Text size={12.5} soft>Entregas que conectam.</Text></View>
        <OnlineSwitch online={desk.online} onError={setMessage} />
      </View>
      {failed ? <Notice kind="error" text="Sem conexão. As corridas podem estar desatualizadas." /> : null}
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}>
        <Image source={require('../../../assets/entregador.webp')} style={{ width: 64, height: 64, borderRadius: 32 }} contentFit="cover" />
        <View style={{ flex: 1 }}>
          <Text size={18} weight="semibold" numberOfLines={1}>{account?.name}</Text>
          <Text size={13} soft>{partner ? 'Entregador parceiro' : `Equipe ${profile?.teams.map((t) => t.name).join(', ') ?? ''}`} · {plural(e.total, 'entrega', 'entregas')}</Text>
        </View>
      </View>
      <Numbers values={[['bag', String(e.today), 'Entregas hoje'], ...(partner ? [['wallet', money(e.today_cents), 'Ganhos hoje'], ['bars', money(e.week.reduce((s, d) => s + d.cents, 0)), 'Em 7 dias']] as [IconName, string, string][] : [['bars', String(e.week.reduce((s, d) => s + d.n, 0)), 'Em 7 dias']] as [IconName, string, string][])]} />
      <TabRow tab={tab} onChange={(t) => (setTab(t), setMessage(null), setAccepted(false))} counts={{ new: desk.available.length, route: desk.mine.length + closed.length }} />
      {/* Some quando a loja libera o pedido: a partir daí o destino é o cliente. */}
      <Notice text={message ?? (!waiting.length ? null : waiting[0].team ? 'Pedido aceito. Retire na loja e toque em “Saí para entregar”.' : 'Corrida aceita. Vá até a loja e fale o código de retirada.')} />
      {tab === 'new' && desk.online && roams(profile) ? <SharingCard delivering={false} /> : null}
      {tab === 'new' ? (desk.available.length ? desk.available.map((r) => <RideCard key={r.id} ride={r} onMoved={moved} />) : desk.online ? <Empty icon="clock" title={partner ? 'Nenhuma corrida nova agora' : 'Nenhum pedido novo agora'} text="Deixe o aplicativo aberto: o sino toca quando a loja chamar." /> : <Empty icon="pause" title="Você está indisponível" text={`Fique disponível para receber ${partner ? 'corridas' : 'os pedidos da loja'}.`} />) : null}
      {tab === 'new' && !partner ? <MoreRides /> : null}
      {tab === 'route' ? (riding ? [...closed.map((r) => <ClosedCard key={r.id} ride={r} />), ...desk.mine.map((r) => <RideCard key={r.id} ride={r} onMoved={moved} />)] : <Empty icon="moto" title="Nenhuma entrega em andamento" />) : null}
      {tab === 'done' ? <Done /> : null}
    </Screen>
  );
}

function OnlineSwitch({ online, onError }: { online: boolean; onError: (text: string | null) => void }) {
  const theme = useTheme();
  const { reload } = useDesk();
  const [busy, setBusy] = useState(false);
  const change = async () => {
    setBusy(true);
    try {
      await api('/courier/online', { online: !online });
      await reload();
      onError(null);
    } catch (e) {
      onError(errorText(e));
    } finally {
      setBusy(false);
    }
  };
  return (
    <Pressable accessibilityRole="switch" accessibilityLabel="Disponível para corridas" accessibilityState={{ checked: online, busy }} disabled={busy} onPress={change} style={({ pressed }) => ({ minHeight: 46, borderRadius: 23, paddingHorizontal: 16, flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: theme.muted, opacity: busy || pressed ? 0.6 : 1 })}>
      <View style={{ width: 13, height: 13, borderRadius: 7, backgroundColor: online ? theme.success : '#8B8D96' }} />
      <Text size={14.5} weight="semibold">{online ? 'Disponível' : 'Indisponível'}</Text>
    </Pressable>
  );
}

function Numbers({ values }: { values: [IconName, string, string][] }) {
  const theme = useTheme();
  return (
    <View style={{ flexDirection: 'row', borderRadius: 16, backgroundColor: theme.surface, paddingVertical: 14 }}>
      {values.map(([icon, value, label], i) => (
        <View key={label} style={{ flex: 1, alignItems: 'center', gap: 3, borderLeftWidth: i ? 1 : 0, borderLeftColor: theme.border, paddingHorizontal: 4 }}>
          <Icon name={icon} size={21} color={theme.textSoft} />
          <Text size={15.5} weight="bold" numberOfLines={1} adjustsFontSizeToFit>{value}</Text>
          <Text size={11.5} soft numberOfLines={1}>{label}</Text>
        </View>
      ))}
    </View>
  );
}

function TabRow({ tab, onChange, counts }: { tab: Tab; onChange: (t: Tab) => void; counts: Partial<Record<Tab, number>> }) {
  const theme = useTheme();
  return (
    <View accessibilityRole="tablist" style={{ flexDirection: 'row', borderBottomWidth: 1, borderBottomColor: theme.border }}>
      {([['new', 'Novos'], ['route', 'Em rota'], ['done', 'Concluídas']] as const).map(([key, label]) => {
        const on = tab === key;
        return (
          <Pressable key={key} accessibilityRole="tab" accessibilityState={{ selected: on }} onPress={() => onChange(key)} style={{ flex: 1, minHeight: 48, flexDirection: 'row', gap: 7, alignItems: 'center', justifyContent: 'center', borderBottomWidth: 3, borderBottomColor: on ? brand.yellow : 'transparent' }}>
            <Text size={14.5} weight={on ? 'semibold' : 'regular'} color={on ? brand.yellow : theme.textSoft}>{label}</Text>
            {counts[key] ? <View style={{ minWidth: 23, height: 23, borderRadius: 12, paddingHorizontal: 6, alignItems: 'center', justifyContent: 'center', backgroundColor: on ? brand.yellow : '#4A4B53' }}><Text size={12} weight="bold" color={on ? brand.graphite : brand.white}>{counts[key]}</Text></View> : null}
          </Pressable>
        );
      })}
    </View>
  );
}

function Done() {
  const theme = useTheme();
  const router = useRouter();
  const load = useLoad<Ride[]>('/courier/rides/done');
  return (
    <Loaded load={load}>
      {(list) =>
        list.length ? (
          list.map((r) => (
            <View key={r.id} style={{ backgroundColor: theme.surface, borderRadius: 16, padding: 12, gap: 10 }}>
              <Pressable accessibilityRole="button" accessibilityLabel={`Ver a entrega ${r.number}, ${r.store.name}`} onPress={() => router.push({ pathname: '/receipt', params: { ride: r.id } })} style={({ pressed }) => ({ flexDirection: 'row', gap: 12, alignItems: 'center', opacity: pressed ? 0.6 : 1 })}>
                <Photo url={r.store.logo} size={50} />
                <View style={{ flex: 1 }}>
                  <Text weight="semibold" numberOfLines={1}>{r.store.name}</Text>
                  <Text size={12.5} soft>#{r.number}{r.completed_at ? ` · ${dayAndTime(r.completed_at)}` : ''}</Text>
                  <Text size={12.5} soft>{r.customer.name}</Text>
                  {r.result ? <Text size={12.5} weight="medium">Não concluída: {r.result.label}</Text> : null}
                </View>
                {earned(r) === null ? <Text size={12.5} soft>Da sua loja</Text> : <Text size={15} weight="bold">{money(earned(r)!)}</Text>}
                <Icon name="right" size={18} color={theme.textSoft} />
              </Pressable>
              {r.rate ? <Button label="Avaliar esta entrega" icon="star" kind="quiet" onPress={() => router.push({ pathname: '/rate', params: { ride: r.id } })} /> : null}
            </View>
          ))
        ) : (
          <Empty icon="check" title="Nenhuma entrega concluída ainda" />
        )
      }
    </Loaded>
  );
}
