import type { Desk } from './types';

/**
 * Corridas que devem estar tocando agora: as que já tocavam e continuam na lista, mais as que acabaram de chegar.
 * `known` é a lista da leitura anterior; nula ao abrir o aplicativo, quando a pessoa já está olhando a tela.
 */
export function nextRinging(ringing: string[], known: ReadonlySet<string> | null, desk: Pick<Desk, 'online'> & { available: { id: string }[] }): string[] {
  if (!desk.online) return [];
  const next = desk.available.map((r) => r.id).filter((id) => ringing.includes(id) || (known !== null && !known.has(id)));
  return next.length === ringing.length && next.every((id) => ringing.includes(id)) ? ringing : next;
}
