export type Point = { lat: number; lng: number };

/** Distância em linha reta, em metros. */
export function distance(a: Point, b: Point): number {
  const rad = Math.PI / 180;
  const h = Math.sin(((b.lat - a.lat) * rad) / 2) ** 2 + Math.cos(a.lat * rad) * Math.cos(b.lat * rad) * Math.sin(((b.lng - a.lng) * rad) / 2) ** 2;
  return 12_742_000 * Math.asin(Math.sqrt(h));
}

/** 430 vira "450 m"; 1240 vira "1,2 km". Arredonda para não prometer uma precisão que o GPS não tem. */
export function distanceText(meters: number): string {
  if (meters < 975) return `${Math.max(50, Math.round(meters / 50) * 50)} m`;
  return `${(meters / 1000).toFixed(1).replace('.', ',')} km`;
}

/** Região que mostra todos os pontos com folga, sem aproximar tanto que as ruas em volta sumam. */
export function regionFor(points: Point[], min = 0.006) {
  const [lats, lngs] = [points.map((p) => p.lat), points.map((p) => p.lng)];
  const [top, bottom, right, left] = [Math.max(...lats), Math.min(...lats), Math.max(...lngs), Math.min(...lngs)];
  return { latitude: (top + bottom) / 2, longitude: (left + right) / 2, latitudeDelta: Math.max(min, (top - bottom) * 1.6), longitudeDelta: Math.max(min, (right - left) * 1.6) };
}
