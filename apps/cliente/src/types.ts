import type { Point } from '@hunger/shared';

export type StoreSummary = {
  slug: string; name: string; kind: string; cuisine: string | null; cuisine_slug: string | null; featured: boolean; promos: number; open: boolean;
  rating: number | null; reviews: number; cover: string | null; fee_from: number | null; free_over: number | null; eta: [number, number] | null; price_level: number;
  delivery?: boolean;
};
export type Option = { id: number; name: string; price: number };
/** `max` nulo é sem limite. `average` e `highest` dividem o item em partes iguais (meio a meio). `rule` e `note` vêm prontos para mostrar. */
export type Group = { id: number; name: string; min: number; max: number | null; pricing: 'sum' | 'average' | 'highest'; rule: string; note: string | null; options: Option[] };
export type Product = { id: string; name: string; description: string | null; price: number; promo_price: number | null; image: string | null;
  /** `extra`: o mínimo que as escolhas obrigatórias somam ao preço. `varies`: o preço depende da escolha. */
  extra: number; varies: boolean; groups: Group[];
};
export type Promotion = Product & { store: { slug: string; name: string } };
export type Store = StoreSummary & {
  favorite: boolean; min_order: number; pickup: boolean; phone: string | null; prep_minutes: number;
  address: { street: string | null; number: string | null; district: string | null; city: string | null; state: string | null };
  menu: { name: string; products: Product[] }[];
  areas: { district: string; fee: number; free_over: number | null; eta: [number, number] }[];
  hours: { weekday: number; opens: string; closes: string }[];
  latest_reviews: { name: string; rating: number; comment: string | null; reply: string | null; at: string }[];
  payments: { key: string; label: string }[];
};
export type Cuisine = { slug: string; name: string; image: string | null };
export type Address = { id: number; label: string; street: string; number: string; complement: string | null; district: string; city: string; state: string; zipcode: string | null; point: Point | null; at_door?: boolean };
/** Só existe com o pedido a caminho. `courier` é nulo enquanto o entregador não compartilha. */
export type Tracking = { courier: (Point & { accuracy: number | null; at: string }) | null; destination: Point | null; near_meters: number };
export type City = { city: string; state: string };
/** Rua e bairro vêm vazios quando o CEP é da cidade inteira. `served`: o Hunger atende a cidade. */
export type Zipcode = City & { street: string; district: string; served: boolean };
export type Quote = { subtotal: number; fee: number; discount: number; total: number; eta: [number, number] };
export type Status = 'new' | 'confirmed' | 'preparing' | 'ready' | 'delivering' | 'completed' | 'cancelled';
/** Existe com o entregador na porta. `wait_until` e `message` só vêm quando ele abriu um problema. */
export type Arrival = { arrived_at: string; wait_until: string | null; message: string | null; coming_at: string | null };
/** Para onde vai o que o cliente paga. `cents` é nulo quando a loja entrega com gente dela e combina o pagamento. */
export type SplitLine = { label: string; cents: number | null; note: string | null };
export type Order = {
  id: string; number: number; status: Status; label: string; type: 'delivery' | 'pickup' | 'counter'; steps: Partial<Record<Status, string>>;
  store: { slug: string; name: string; logo: string | null; phone: string | null };
  items: { name: string; options: string | null; quantity: number; total: number; image: string | null }[];
  subtotal: number; fee: number; discount: number; total: number; payment: string; change_for: number | null; notes: string | null; cancel_reason: string | null;
  eta: [string, string]; address: Omit<Address, 'id' | 'label' | 'zipcode' | 'point' | 'at_door'> | null; tracking: Tracking | null; delivery_code: string | null; courier: string | null; rating: number | null; can_cancel: boolean; can_review: boolean;
  split?: SplitLine[];
  at_door?: boolean; arrival?: Arrival | null;
  /** O entregador foi até lá e a entrega não se concluiu; o `status` é "cancelled". */
  failed?: boolean;
};
