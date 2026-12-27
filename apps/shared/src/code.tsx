import { View } from 'react-native';

import { brand } from './theme';
import { Text } from './ui';

/** Código para falar em voz alta: números grandes e separados. */
export function SpokenCode({ title, code, hint }: { title: string; code: string; hint: string }) {
  return (
    <View accessible accessibilityLabel={`${title}: ${[...code].join(' ')}. ${hint}`} style={{ alignItems: 'center', gap: 6, borderRadius: 18, backgroundColor: brand.yellow, padding: 16 }}>
      <Text size={14} weight="semibold" color={brand.graphite} center>{title}</Text>
      <Text size={40} weight="bold" color={brand.graphite} style={{ letterSpacing: 10, marginRight: -10 }}>{code}</Text>
      <Text size={13} color={brand.graphite} center>{hint}</Text>
    </View>
  );
}
