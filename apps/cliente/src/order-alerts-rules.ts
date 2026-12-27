import type { Order, Status } from './types';

type Followed = Pick<Order, 'id' | 'number' | 'status' | 'type' | 'store' | 'cancel_reason'>;
/** Última etapa que a pessoa já viu, por pedido. */
export type Known = Record<string, Status>;
export type Alert = { order: string; status: Status; kind: 'thumb' | 'step' | 'review' | 'cancelled'; title: string; text: string };

const RANK: Record<Status, number> = { new: 0, confirmed: 1, preparing: 2, ready: 3, delivering: 4, completed: 5, cancelled: 6 };

export function alertFor(order: Followed): Alert {
  const delivery = order.type === 'delivery';
  const store = order.store.name;
  const messages: Record<Status, [Alert['kind'], string, string]> = {
    new: ['thumb', 'Pedido enviado!', `Agora é com ${store}. Avisamos cada passo por aqui.`],
    confirmed: ['thumb', 'Pedido confirmado!', `${store} aceitou o seu pedido.`],
    preparing: ['step', 'Em preparo', `${store} está preparando o seu pedido.`],
    ready: delivery ? ['step', 'Pedido pronto', 'Aguardando o entregador buscar.'] : ['step', 'Pronto para retirar!', `Já pode buscar em ${store}.`],
    delivering: ['step', 'Pedido a caminho!', 'O entregador já está com o seu pedido.'],
    completed: ['review', delivery ? 'Pedido entregue!' : 'Pedido retirado!', `Conte como foi pedir em ${store}.`],
    cancelled: ['cancelled', 'Pedido cancelado', order.cancel_reason ? `Motivo: ${order.cancel_reason}` : `O pedido em ${store} foi cancelado.`],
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
