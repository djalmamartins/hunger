import type { Point } from './geo';
import type { IconName } from './icon-paths';
import { Text } from './ui';

export type Pin = { id: string; point: Point; icon: IconName; label: string; dark?: boolean };
/** Na web não há mapa: a versão web serve só para testes. */
export const hasMaps = false;

export function LiveMap({ pins }: { pins: Pin[]; also?: Point | null; me?: boolean; height?: number }) {
  return <Text soft>Mapa: {pins.map((p) => p.label).join(', ')}</Text>;
}

export function PointPicker(_: { start: Point | null; found: boolean; onChange: (point: Point) => void }) {
  return null;
}
