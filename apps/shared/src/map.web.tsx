import type { Point } from './geo';
import type { IconName } from './icon-paths';
import { Text } from './ui';

export type Pin = { id: string; point: Point; icon: IconName; label: string; dark?: boolean };
export type GuideProps = { line: Point[]; to: Point | null; icon: IconName; label: string; me: Point | null; bearing: number | null; showMe: boolean };
/** Na web não há mapa: a versão web serve só para testes. */
export const hasMaps = false;

export function LiveMap({ pins }: { pins: Pin[]; also?: Point | null; me?: boolean; height?: number }) {
  return <Text soft>Mapa: {pins.map((p) => p.label).join(', ')}</Text>;
}

export function GuideMap({ line, label, bearing }: GuideProps) {
  return <Text soft style={{ flex: 1 }}>Mapa: {label}, {line.length} pontos, {bearing === null ? 'sem direção' : `${Math.round(bearing)}°`}</Text>;
}

export function PointPicker(_: { start: Point | null; found: boolean; onChange: (point: Point) => void }) {
  return null;
}
