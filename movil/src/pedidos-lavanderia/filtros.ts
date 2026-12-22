// Los filtros de los pedidos de la lavandería y su orden (pedidos-lavanderia-E23; C-327 y C-328). Lo nuevo va siempre
// hasta arriba, del que llegó al último al primero; después lo que se quedó sin repartidor y lo que está en proceso, de
// la recolección más próxima a la más lejana, que es lo que urge. El servidor dice cuáles son activos y cuáles cerrados;
// aquí solo se agrupan.
import { tieneRepartidor } from '../asignacion/api';
import type { PedidoDeLaLavanderia } from './api';

export type FiltroDeLaLavanderia = 'todos' | 'nuevos' | 'sin-repartidor' | 'en-proceso' | 'rechazados' | 'cancelados';

type PedidoQueSeFiltra = Pick<
  PedidoDeLaLavanderia,
  'estado' | 'por_responder' | 'repartidor' | 'asignable' | 'ventana' | 'confirmado_en'
>;

/**
 * Le falta quien lo lleve: el repartidor lo rechazó, o la lavandería ya lo aceptó y todavía no lo asigna. Uno que la
 * lavandería recolectó ella misma sigue su curso sin repartidor.
 */
export function leFaltaRepartidor(
  pedido: Pick<PedidoDeLaLavanderia, 'estado' | 'por_responder' | 'repartidor' | 'asignable'>,
): boolean {
  if (pedido.por_responder || !pedido.asignable || tieneRepartidor(pedido)) {
    return false;
  }
  return pedido.repartidor !== null || pedido.estado.codigo === 'aceptado';
}

function delMasNuevo(uno: PedidoQueSeFiltra, otro: PedidoQueSeFiltra): number {
  return (otro.confirmado_en ?? '').localeCompare(uno.confirmado_en ?? '');
}

function deLaRecoleccionMasProxima(uno: PedidoQueSeFiltra, otro: PedidoQueSeFiltra): number {
  return Date.parse(uno.ventana.inicio) - Date.parse(otro.ventana.inicio);
}

/** Los pedidos de cada filtro, ya ordenados. Los cerrados llegan del servidor en su orden; null si no han llegado. */
export function pedidosPorFiltro<P extends PedidoQueSeFiltra>(
  activos: readonly P[],
  cerrados: readonly P[] | null,
): Record<FiltroDeLaLavanderia, P[] | null> {
  const nuevos = activos.filter((pedido) => pedido.por_responder).sort(delMasNuevo);
  const sinRepartidor = activos.filter(leFaltaRepartidor).sort(deLaRecoleccionMasProxima);
  const enProceso = activos
    .filter((pedido) => !pedido.por_responder && !leFaltaRepartidor(pedido))
    .sort(deLaRecoleccionMasProxima);
  const conEstado = (codigo: string) => cerrados?.filter(({ estado }) => estado.codigo === codigo) ?? null;
  return {
    todos: [...nuevos, ...sinRepartidor, ...enProceso],
    nuevos,
    'sin-repartidor': sinRepartidor,
    'en-proceso': enProceso,
    rechazados: conEstado('rechazado'),
    cancelados: conEstado('cancelado'),
  };
}
