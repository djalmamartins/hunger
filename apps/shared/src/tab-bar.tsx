import { Pressable, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Icon } from './icon';
import type { IconName } from './icon-paths';
import { brand, useTheme } from './theme';
import { Text } from './ui';

type Item = { name: string; label: string; icon: IconName; badge?: number };
type BarProps = { state: { index: number; routes: { key: string; name: string }[] }; navigateToTab: (routeKey: string) => void };

/** Barra de abas igual nos dois aplicativos. */
export function TabBar({ items, state, navigateToTab }: BarProps & { items: Item[] }) {
  const theme = useTheme();
  const insets = useSafeAreaInsets();
  const active = state.routes[state.index]?.name;
  return (
    <View accessibilityRole="tablist" style={{ flexDirection: 'row', justifyContent: 'center', borderTopWidth: 1, borderTopColor: theme.border, backgroundColor: theme.background, paddingTop: 6, paddingBottom: Math.max(insets.bottom, 8) }}>
      {items.map((item) => {
        const route = state.routes.find((r) => r.name === item.name);
        const on = item.name === active;
        const color = on ? (theme.dark ? brand.yellow : theme.text) : theme.textSoft;
        return (
          <Pressable key={item.name} accessibilityRole="tab" accessibilityLabel={item.badge ? `${item.label}, ${item.badge}` : item.label} accessibilityState={{ selected: on }} onPress={() => route && navigateToTab(route.key)} style={{ flex: 1, maxWidth: 140, minHeight: 50, alignItems: 'center', justifyContent: 'center', gap: 2 }}>
            <View>
              <Icon name={item.icon} size={24} color={on ? brand.yellow : color} />
              {item.badge ? <View style={{ position: 'absolute', top: -2, right: -5, width: 10, height: 10, borderRadius: 5, backgroundColor: brand.yellow }} /> : null}
            </View>
            <Text size={11.5} weight={on ? 'semibold' : 'regular'} color={color} maxFontSizeMultiplier={1.2}>
              {item.label}
            </Text>
          </Pressable>
        );
      })}
    </View>
  );
}
