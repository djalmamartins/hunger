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
