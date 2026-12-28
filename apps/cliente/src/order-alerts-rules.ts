import { firstName } from '../../shared/src/format.ts';
import { distance, distanceText, type Point } from '../../shared/src/geo.ts';
import type { Order, Status, Tracking } from './types';

type Followed = Pick<Order, 'id' | 'number' | 'status' | 'type' | 'store' | 'cancel_reason' | 'failed' | 'pix'>;
/** Última etapa que a pessoa já viu, por pedido. */
export type Known = Record<string, Status>;
export type Alert = { order: string; status: Status; kind: 'thumb' | 'step' | 'review' | 'cancelled' | 'arrived'; title: string; text: string };

const RANK: Record<Status, number> = { new: 0, confirmed: 1, preparing: 2, ready: 3, delivering: 4, completed: 5, cancelled: 6 };

export function alertFor(order: Followed): Alert {
  const delivery = order.type === 'delivery';
  const store = order.store.name;
  const messages: Record<Status, [Alert['kind'], string, string]> = {
    new: order.pix?.state === 'waiting' ? ['thumb', 'Falta só o Pix!', `Pague para ${store} começar o preparo.`] : ['thumb', 'Pedido enviado!', `Agora é com ${store}. Avisamos cada passo por aqui.`],
    confirmed: ['thumb', 'Pedido confirmado!', `${store} aceitou o seu pedido.`],
    preparing: ['step', 'Em preparo', `${store} está preparando o seu pedido.`],
    ready: delivery ? ['step', 'Pedido pronto', 'Aguardando o entregador buscar.'] : ['step', 'Pronto para retirar!', `Já pode buscar em ${store}.`],
    delivering: ['step', 'Pedido a caminho!', 'O entregador já está com o seu pedido.'],
    completed: ['review', delivery ? 'Pedido entregue!' : 'Pedido retirado!', `Conte como foi pedir em ${store}.`],
    cancelled: order.failed ? ['cancelled', 'Entrega não concluída', order.cancel_reason ?? `O seu pedido em ${store} não foi entregue.`] : ['cancelled', 'Pedido cancelado', order.cancel_reason ? `Motivo: ${order.cancel_reason}` : `O pedido em ${store} foi cancelado.`],
  };
  const [kind, title, text] = messages[order.status];
  return { order: order.id, status: order.status, kind, title, text };
}

/**
 * Compara os pedidos com o que a pessoa já viu. Pedido que aparece pela primeira vez só é anotado: quem acabou de
 * instalar não recebe aviso de pedido antigo. Resposta atrasada, com etapa anterior, é ignorada. Se o pedido andou
 * várias etapas enquanto o aplicativo estava fechado, vale só a última.
 */
export function compare(known: Known, orders: Followed[]): { known: Known; alerts: Alert[] } {
  const next = { ...known };
  const alerts: Alert[] = [];
  for (const order of orders) {
    const seen = known[order.id];
    if (seen !== undefined && RANK[order.status] <= RANK[seen]) continue;
    next[order.id] = order.status;
    if (seen !== undefined) alerts.push(alertFor(order));
  }
  return { known: next, alerts };
}

type Arrived = Pick<Order, 'id' | 'status' | 'courier' | 'at_door' | 'arrival'>;
export const courierName = (order: Pick<Order, 'courier'>) => (order.courier ? firstName(order.courier) : 'O entregador');
export const arrivedTitle = (order: Arrived) => `${courierName(order)} chegou. ${order.at_door ? 'Pode abrir a porta?' : 'Pode descer?'}`;

/** O que já foi avisado sobre a chegada: a primeira vez e cada mensagem nova pedem um aviso. */
export const arrivalKey = (order: Arrived) => `${order.id} ${order.arrival?.message ?? ''}`;

/** Aviso de que o entregador chegou, ou nulo antes disso e depois que a pessoa disse que está indo. */
export function arrivalAlert(order: Arrived): Alert | null {
  if (order.status !== 'delivering' || !order.arrival || order.arrival.coming_at) return null;
  return { order: order.id, status: 'delivering', kind: 'arrived', title: arrivedTitle(order), text: order.arrival.message ?? 'Tenha o código do pedido em mãos.' };
}

/** GPS com margem de erro maior que esta não serve para dizer que o entregador chegou perto. */
const MAX_ERROR = 200;

/** Aviso de que o entregador está chegando, ou nulo enquanto ele está longe ou a posição não é confiável. */
export function nearAlert(order: { id: string; status: Status }, tracking: Tracking, home: Point): Alert | null {
  const { courier, near_meters } = tracking;
  if (order.status !== 'delivering' || !courier || (courier.accuracy ?? 0) > MAX_ERROR) return null;
  const meters = distance(courier, home);
  return meters > near_meters ? null : { order: order.id, status: 'delivering', kind: 'step', title: 'O entregador está perto!', text: `A cerca de ${distanceText(meters)} de você.` };
}
