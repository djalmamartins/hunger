import type { Group, Option, Product } from './types';

/** A mesma regra de `source/Catalog/Choices.php`. Aqui é só prévia: quem confere e cobra é o servidor. */
const inGroup = (group: Group, picked: number[]) => group.options.filter((o) => picked.includes(o.id));

function groupPrice(group: Group, options: Option[]): number {
  if (!options.length) return 0;
  const sum = options.reduce((total, o) => total + o.price, 0);
  if (group.pricing === 'highest') return Math.max(...options.map((o) => o.price));
  return group.pricing === 'average' ? Math.round(sum / options.length) : sum;
}

export const isFull = (group: Group, picked: number[]) => group.max !== null && group.max > 1 && inGroup(group, picked).length >= group.max;

/** Com máximo 1, a nova escolha troca a anterior. A escolha única obrigatória não se desmarca. */
export function toggle(group: Group, picked: number[], id: number): number[] {
  if (picked.includes(id)) return group.max === 1 && group.min === 1 ? picked : picked.filter((x) => x !== id);
  if (group.max === 1) return [...picked.filter((x) => !group.options.some((o) => o.id === x)), id];
  return isFull(group, picked) ? picked : [...picked, id];
}

/** Primeiro grupo obrigatório ainda sem escolha suficiente. */
export const missing = (groups: Group[], picked: number[]) => groups.find((g) => inGroup(g, picked).length < g.min) ?? null;

export const unitPrice = (product: Pick<Product, 'price' | 'promo_price' | 'groups'>, picked: number[]) =>
  (product.promo_price ?? product.price) + product.groups.reduce((sum, g) => sum + groupPrice(g, inGroup(g, picked)), 0);

/** Na ordem da loja; o que divide o item sai como "1/2 Calabresa". */
export const pickedOptions = (groups: Group[], picked: number[]) =>
  groups.flatMap((g) => {
    const options = inGroup(g, picked);
    const part = g.pricing !== 'sum' && options.length > 1 ? `1/${options.length} ` : '';
    return options.map((o) => ({ id: o.id, name: part + o.name }));
  });
