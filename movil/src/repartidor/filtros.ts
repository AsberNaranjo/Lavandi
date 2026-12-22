// Los filtros de los pedidos del repartidor y su orden (repartidor-E57; C-327 y C-328): lo nuevo siempre hasta arriba,
// del que se le asignó al último al primero, y después lo que lleva en curso, de la recolección más próxima a la más
// lejana. Lo entregado está en su historial de entregas.
import type { PedidoCerradoDelRepartidor, PedidoDelRepartidor } from './api';

export type FiltroDelRepartidor = 'todos' | 'nuevos' | 'en-curso' | 'rechazados' | 'cancelados';

export function pedidosEnCurso(pedidos: readonly PedidoDelRepartidor[]) {
  const nuevos = pedidos
    .filter((pedido) => pedido.por_responder)
    .sort((uno, otro) => (otro.ofrecido_en ?? '').localeCompare(uno.ofrecido_en ?? ''));
  const enCurso = pedidos
    .filter((pedido) => !pedido.por_responder)
    .sort((uno, otro) => Date.parse(uno.ventana.inicio) - Date.parse(otro.ventana.inicio));
  return { todos: [...nuevos, ...enCurso], nuevos, 'en-curso': enCurso };
}

export function pedidosCerrados(cerrados: readonly PedidoCerradoDelRepartidor[] | null) {
  return {
    rechazados: cerrados?.filter(({ situacion }) => situacion === 'rechazado') ?? null,
    cancelados: cerrados?.filter(({ situacion }) => situacion === 'cancelado') ?? null,
  };
}
