import { brand, money, plural, Row, Screen, Text, useTheme } from '@hunger/shared';
import { View } from 'react-native';

import { useDesk } from '@/desk';

const DAYS = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

export default function EarningsScreen() {
  const theme = useTheme();
  const { desk, reload } = useDesk();
  const week = desk?.earnings.week ?? [];
  const best = Math.max(1, ...week.map((d) => d.cents));
  const weekday = (day: string) => DAYS[new Date(`${day}T12:00:00`).getDay()];
  return (
    <Screen bottomInset={false} onRefresh={reload}>
      <Text size={22} weight="bold" accessibilityRole="header">Ganhos</Text>
      <View style={{ backgroundColor: theme.surface, borderRadius: 18, borderWidth: 1, borderColor: theme.border, padding: 16 }}>
        <Text size={13} soft>Últimos 7 dias</Text>
        <Text size={32} weight="bold">{money(week.reduce((s, d) => s + d.cents, 0))}</Text>
        <Text size={13} soft>{plural(week.reduce((s, d) => s + d.n, 0), 'entrega', 'entregas')}</Text>
        <View style={{ flexDirection: 'row', gap: 10, height: 140, marginTop: 18, alignItems: 'flex-end' }}>
          {week.map((d) => (
            <View key={d.day} accessible accessibilityLabel={`${weekday(d.day)}: ${money(d.cents)}`} style={{ flex: 1, alignItems: 'center', gap: 6 }}>
              <View style={{ width: '100%', maxWidth: 38, height: Math.max(3, (d.cents / best) * 108), backgroundColor: d.cents ? brand.yellow : theme.muted, borderTopLeftRadius: 5, borderTopRightRadius: 5 }} />
              <Text size={11.5} soft maxFontSizeMultiplier={1.2}>{weekday(d.day)}</Text>
            </View>
          ))}
        </View>
      </View>
      <View>{[...week].reverse().map((d) => <Row key={d.day} label={`${d.day.slice(8)}/${d.day.slice(5, 7)} · ${plural(d.n, 'entrega', 'entregas')}`} value={money(d.cents)} />)}</View>
    </Screen>
  );
}
