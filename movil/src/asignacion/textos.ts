// Los textos de la asignación de un pedido a un repartidor (repartidor-E38 a E42), juntos para revisarlos en un solo
// lugar. Los usan el monitoreo y la asignación de la administración, y los pedidos y la asignación de la lavandería.
import { tieneRepartidor, type PedidoQueSeAsigna, type RepartidorDelPedido, type RepartidorQueSeAsigna } from './api';

export const TEXTOS_DE_LA_ASIGNACION = {
  titulo: 'Asignar repartidor',
  asignarRepartidor: 'Asignar repartidor',
  reasignar: 'Reasignar',
  asignar: 'Asignar',
  asignado: 'Asignado',
  repartidores: 'Repartidores',
  tusRepartidores: 'Tus repartidores',
  soloLosTuyos:
    'Solo salen los repartidores de tu lavandería que ya están autorizados. A los independientes les asigna pedidos la administración.',
  deTuLavanderia: 'De tu lavandería',
  independiente: 'Independiente',
  cargando: 'Cargando los repartidores…',
  sinRepartidor: 'Sin repartidor',
  sinNombre: 'Repartidor sin nombre',
  noSeAsigna: 'Este pedido ya no se puede asignar.',
  intentarDeNuevo: 'Intentar de nuevo',
  // El pedido que su repartidor rechazó (repartidor-E54).
  faltaRepartidor: 'Falta repartidor',
  asignarAOtro: 'Asignar a otro',
  rechazoEste: 'Rechazó este pedido',
  // Varios pedidos a la vez (repartidor-E55).
  asignarVarios: 'Asignar varios',
  tituloDeVarios: 'Asignar varios pedidos',
  queHacerConVarios: 'Marca los pedidos y elige quién los lleva. Puedes repetirlo con otro repartidor.',
  pedidosSinRepartidor: 'Pedidos sin repartidor',
  marcarTodos: 'Marcar todos',
  quitarMarcas: 'Quitar marcas',
  quienLosLleva: '¿Quién los lleva?',
  marcaUnPedido: 'Marca al menos un pedido',
  eligeAlRepartidor: 'Elige al repartidor',
  todosTienen: 'Todos tus pedidos ya tienen repartidor.',
  lesLlega: 'Le llegan para aceptarlos o rechazarlos.',
  // Lo que pasa al asignar, en el diálogo.
  leLlega: 'Le llega para aceptarlo o rechazarlo.',
  // La lista vacía: la administración ve los de la plaza; la lavandería, solo los suyos (C-260).
  sinRepartidoresDeLaPlaza: 'No hay repartidores activos en la plaza de este pedido.',
  sinRepartidoresDeLaLavanderia:
    'No tienes repartidores activos. Regístralos en "Mis repartidores"; podrás asignarles pedidos cuando la administración los autorice.',
  // El 409 sin mensaje del servidor: el pedido o el repartidor ya cambiaron.
  yaCambio: 'El pedido ya cambió. Revisa cómo está.',
} as const;

function nombreDe(repartidor: Pick<RepartidorDelPedido, 'nombre'>): string {
  return repartidor.nombre ?? TEXTOS_DE_LA_ASIGNACION.sinNombre;
}

/**
 * Quién reparte el pedido, en una línea: "Sin repartidor", "Ana · por aceptar", "Ana · aceptado" o "Ana · lo rechazó:
 * No tengo lugar en la moto.".
 */
export function repartidorEnTexto(repartidor: RepartidorDelPedido | null): string {
  if (repartidor === null) {
    return TEXTOS_DE_LA_ASIGNACION.sinRepartidor;
  }
  const nombre = nombreDe(repartidor);
  switch (repartidor.asignacion) {
    case 'aceptado':
      return `${nombre} · aceptado`;
    case 'rechazado':
      return `${nombre} · lo rechazó: ${repartidor.motivo ?? ''}`.trimEnd();
    default:
      return `${nombre} · por aceptar`;
  }
}

/** El botón del pedido: "Asignar repartidor", o "Reasignar" si ya hay alguien que lo lleva o que no responde. */
export function botonDeLaAsignacion(pedido: Pick<PedidoQueSeAsigna, 'repartidor'>): string {
  return tieneRepartidor(pedido) ? TEXTOS_DE_LA_ASIGNACION.reasignar : TEXTOS_DE_LA_ASIGNACION.asignarRepartidor;
}

/** "Beto de prueba lo rechazó: Se me ponchó la llanta." */
export function quienLoRechazo(repartidor: RepartidorDelPedido): string {
  return `${nombreDe(repartidor)} lo rechazó${repartidor.motivo ? `: ${repartidor.motivo}` : '.'}`;
}

/** "1 pedido", "3 pedidos". */
function cuantosPedidos(cuantos: number): string {
  return cuantos === 1 ? '1 pedido' : `${cuantos} pedidos`;
}

/** El botón de varios: qué falta por elegir o "Asignar 3 pedidos a Beto" (repartidor-E55). */
export function botonDeVarios(cuantos: number, repartidor: RepartidorQueSeAsigna | null): string {
  if (cuantos === 0) {
    return TEXTOS_DE_LA_ASIGNACION.marcaUnPedido;
  }
  return repartidor ? `Asignar ${cuantosPedidos(cuantos)} a ${nombreDe(repartidor)}` : TEXTOS_DE_LA_ASIGNACION.eligeAlRepartidor;
}

/** "Asignaste 3 pedidos a Beto." */
export function asignasteVarios(cuantos: number, repartidor: RepartidorQueSeAsigna): string {
  return `Asignaste ${cuantosPedidos(cuantos)} a ${nombreDe(repartidor)}.`;
}

/** "No se asignó el pedido 7KQ2M9XA: El pedido ya no se puede asignar." */
export function noSeAsigno(folio: string, porque: string): string {
  return `No se asignó el pedido ${folio}: ${porque}`;
}

/** "Motocicleta · Lavandería de prueba", o "Motocicleta · Independiente" si no es de ninguna lavandería. */
export function detalleDelRepartidor(repartidor: RepartidorQueSeAsigna): string {
  return [repartidor.tipo_vehiculo, repartidor.lavanderia ?? TEXTOS_DE_LA_ASIGNACION.independiente].filter(Boolean).join(' · ');
}

/** "¿Asignar el pedido 7KQ2M9XA a Ana?" */
export function confirmarLaAsignacion(folio: string, repartidor: RepartidorQueSeAsigna): string {
  return `¿Asignar el pedido ${folio} a ${nombreDe(repartidor)}?`;
}

/**
 * Lo que pasa al confirmar: le llega al elegido para aceptarlo o rechazarlo, y, si otro lo tenía, ese deja de verlo.
 */
export function queCambiaAlAsignar(pedido: Pick<PedidoQueSeAsigna, 'repartidor'>, elegido: RepartidorQueSeAsigna): string {
  const actual = pedido.repartidor;
  return actual !== null && tieneRepartidor(pedido) && actual.id_publico !== elegido.id_publico
    ? `${TEXTOS_DE_LA_ASIGNACION.leLlega} ${nombreDe(actual)} deja de tenerlo.`
    : TEXTOS_DE_LA_ASIGNACION.leLlega;
}
