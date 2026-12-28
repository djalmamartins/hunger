import type { Point } from '@hunger/shared';

export type CourierStatus = 'none' | 'draft' | 'pending' | 'approved' | 'rejected' | 'blocked';
export type DocumentKind = 'selfie' | 'license' | 'vehicle';
export type Team = { id: string; name: string; logo: string | null; city: string | null };
export type Profile = {
  name: string; status: CourierStatus; online: boolean; note: string | null; cities: string[];
  /** Aprovado pelo Hunger ou da equipe de alguma loja. */
  can_work: boolean;
  teams: Team[];
  /** Aprovado que também é de uma equipe: se recebe corrida das outras lojas. */
  other_stores: boolean;
  signup: { vehicle: string; city: string | null; document: string | null; birth_date: string | null; plate: string | null; license_number: string | null; license_expires_on: string | null; pix_key: string | null };
  documents: DocumentKind[]; missing: { key: string; label: string }[]; applied_at: string | null;
};
export type PaymentMethod = 'pix' | 'card' | 'cash';
export type Ride = {
  id: string; number: number; status: 'ready' | 'delivering' | 'completed';
  /** Pedido da loja em que ele trabalha: sem valor aqui e sem código de retirada. */
  team: boolean; earning: number | null;
  items: { name: string; options: string | null; quantity: number }[];
  store: { name: string; logo: string | null; phone: string | null; address: string; district: string | null; city: string; state: string; point: Point | null };
  /** Segundos que restam enquanto a corrida é só dele; nulo quando está aberta para todos. */
  offer_seconds: number | null;
  customer: { name: string; phone: string | null; address: string | null; district: string | null; point: Point | null };
  /** O entregador fala este código na loja, que libera o pedido. Só entre o aceite e a retirada. */
  pickup_code: string | null;
  charge: { total: number; payment: string; payment_method: PaymentMethod; change_for: number | null } | null; notes: string | null; completed_at: string | null;
  /** Só na entrega concluída. `code` nulo sem `released`: entrega de antes de o código ser guardado. */
  receipt?: { code: string | null; released: boolean; total: number; payment: string | null } | null;
};
export type Earnings = { today: number; today_cents: number; total: number; week: { day: string; cents: number; n: number }[] };
export type Desk = { online: boolean; available: Ride[]; mine: Ride[]; earnings: Earnings };
