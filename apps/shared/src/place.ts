import { geocodeAsync, requestForegroundPermissionsAsync } from 'expo-location';
import { useEffect, useState } from 'react';
import { Platform } from 'react-native';

import type { Point } from './geo';

const found = new Map<string, Promise<Point | null>>();

/** Procura um endereço escrito com o buscador do próprio aparelho (Apple ou Google). Sem resultado, devolve nulo. */
export function findPlace(text: string): Promise<Point | null> {
  const saved = found.get(text);
  if (saved) return saved;
  const search = geocodeAsync(text).then(
    ([first]) => (first ? { lat: first.latitude, lng: first.longitude } : null),
    () => null,
  );
  found.set(text, search);
  // Falha pode ser só falta de internet: na próxima vez procura de novo.
  search.then((point) => point ?? found.delete(text));
  return search;
}

/** Ponto já conhecido ou, na falta dele, o que o aparelho achar pelo endereço escrito. */
export function usePlace(known: Point | null | undefined, text: string | null): Point | null {
  const [place, setPlace] = useState<{ text: string; point: Point | null } | null>(null);
  useEffect(() => {
    if (known || !text) return;
    let active = true;
    findPlace(text).then((point) => active && setPlace({ text, point }));
    return () => {
      active = false;
    };
  }, [known, text]);
  return known ?? (place && place.text === text ? place.point : null);
}

/** O Android só procura endereços com a localização liberada; o iPhone não precisa. */
export async function allowSearch(): Promise<void> {
  if (Platform.OS === 'android') await requestForegroundPermissionsAsync().catch(() => null);
}

/** O mesmo para uma lista de lugares, cada um com a sua chave. */
export function usePlaces(places: { key: string; known: Point | null; text: string | null }[]): Record<string, Point | null> {
  const [points, setPoints] = useState<Record<string, Point | null>>({});
  const missing = places.filter((p) => !p.known && p.text).map((p) => p.text!);
  const wanted = JSON.stringify([...new Set(missing)]);
  useEffect(() => {
    let active = true;
    for (const text of JSON.parse(wanted) as string[]) findPlace(text).then((point) => active && setPoints((now) => ({ ...now, [text]: point })));
    return () => {
      active = false;
    };
  }, [wanted]);
  return Object.fromEntries(places.map((p) => [p.key, p.known ?? (p.text ? (points[p.text] ?? null) : null)]));
}
