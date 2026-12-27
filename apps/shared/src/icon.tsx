import { SvgXml } from 'react-native-svg';

import { paths, type IconName } from './icon-paths';
import { brand, useTheme } from './theme';

export function Icon({ name, size = 22, color, fill = false }: { name: IconName; size?: number; color?: string; fill?: boolean }) {
  const theme = useTheme();
  const stroke = color ?? theme.text;
  const xml = `<svg viewBox="0 0 24 24" fill="${fill ? stroke : 'none'}" stroke="${stroke}" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${paths[name]}</svg>`;
  return <SvgXml xml={xml} width={size} height={size} />;
}

const LETTERS =
  'M122 65H227.5V210A171 169 0 0 1 468 364V550H366.5V365A69.5 70 0 0 0 227.5 365V550H122ZM907 364A171 169 0 0 1 1249 364V550H1147.5V365A69.5 70 0 0 0 1008.5 365V550H907V364ZM1264.5 377A184.5 181 0 0 1 1633.5 377V557A184.5 181 0 0 1 1449 738A174 181 0 0 1 1278 590H1379A79 78 0 0 0 1528.5 565V535A184.5 181 0 0 1 1264.5 377ZM1369 376A79.5 82 0 0 0 1528 376A79.5 82 0 0 0 1369 376ZM2016 410H1757A81 86 0 0 0 1904 434L2005.2 446A183 181 0 1 1 2016 410ZM1760 340H1912A79 72 0 0 0 1760 340ZM2040 550V372A172 171 0 0 1 2212 201H2249V305H2221A82 78 0 0 0 2138.5 383V550Z';
const BITTEN_U = 'M498.5 226A240 240 0 0 0 600 302V370A89.5 91.5 0 0 0 779 370V302A240 240 0 0 0 880.5 226V373A191 184.5 0 0 1 498.5 373Z';

/** Logo aprovada: o "u" amarelo mordido no topo. */
export function Logo({ width = 120, onDark }: { width?: number; onDark?: boolean }) {
  const theme = useTheme();
  const letters = (onDark ?? theme.dark) ? brand.white : brand.graphite;
  const xml = `<svg viewBox="122 65 2127 673"><path fill="${letters}" fill-rule="evenodd" d="${LETTERS}"/><path fill="${brand.yellow}" d="${BITTEN_U}"/></svg>`;
  return <SvgXml xml={xml} width={width} height={(width * 673) / 2127} accessibilityLabel="Hunger" />;
}
