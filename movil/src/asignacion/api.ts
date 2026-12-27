// Lo que comparten la administración y la lavandería al asignar un pedido a un repartidor (NSV-2026-001-v8.pdf:18:ANEXO
// A, Sección A.3, Módulo C #2, "Pedidos asignados", sin asignación automática; C-260; repartidor-E38 a E42): cómo llega
// quién reparte el pedido, cómo llegan los repartidores que se le pueden asignar y cómo se leen, campo por campo. Las
// rutas son de cada módulo (src/administracion/monitoreo/asignacion.ts y src/pedidos-lavanderia/api.ts); el contrato
// está en los comentarios de servidor/app/Http/Controllers/Api/Administracion/AsignacionDelMonitoreoController.php y
// servidor/app/Http/Controllers/Api/AsignacionDeLaLavanderiaController.php.
//
// Quién reparte el pedido, en "repartidor" de cada pedido (App\Repartidores\RepartidorDelPedido):
//
//     null                                         nunca se asignó
//     {
//       "id_publico": "01jd8x6m3v2c9q4w5e7r8t0r01", el repartidor
//       "nombre": "Repartidor de prueba",          el de su cuenta; null si la cuenta no tiene
//       "asignacion": "ofrecido",                  "ofrecido" mientras no responde, "aceptado" o "rechazado"
//       "motivo": null                             el motivo del rechazo; null si no lo rechazó
//     }
//     "asignable": true                            si se le puede asignar uno ahora
//
// Un repartidor que se puede asignar, en "repartidores" (App\Http\Resources\RepartidorQueSeAsignaResource):
//
//     { "id_publico": "01jd8x6m3v2c9q4w5e7r8t0r01", "nombre": "Repartidor de prueba", "tipo_vehiculo": "Motocicleta",
//       "lavanderia": "Lavandería de prueba" | null }
import type { Falla } from '../configuracion/api';
import { esObjeto } from '../configuracion/lectura';

/** Por qué no salió una consulta o una asignación: las fallas generales, el 409 y el 404. */
export type FallaDeLaAsignacion = Falla | { ok: false; motivo: 'conflicto' | 'no-existe'; mensaje?: string };

export type ResultadoDeLaAsignacion<T> = { ok: true; datos: T } | FallaDeLaAsignacion;

/** Cómo va la oferta del pedido al repartidor. */
export const ASIGNACIONES = ['ofrecido', 'aceptado', 'rechazado'] as const;
export type EstadoDeLaAsignacion = (typeof ASIGNACIONES)[number];

/** Quién reparte el pedido: la oferta más reciente que no se retiró. */
export interface RepartidorDelPedido {
  id_publico: string;
  nombre: string | null;
  asignacion: EstadoDeLaAsignacion;
  /** El motivo del rechazo; null si no lo rechazó. */
  motivo: string | null;
}

/** Un repartidor al que se le puede asignar el pedido. */
export interface RepartidorQueSeAsigna {
  id_publico: string;
  nombre: string | null;
  tipo_vehiculo: string;
  /** La lavandería con la que trabaja; null si no es de ninguna. */
  lavanderia: string | null;
}

/** Lo que la pantalla de la asignación lee del pedido, igual en la administración y en la lavandería. */
export interface PedidoQueSeAsigna {
  id_publico: string;
  folio: string;
  estado: { codigo: string; nombre: string };
  repartidor: RepartidorDelPedido | null;
  asignable: boolean;
}

/** El pedido con los repartidores que se le pueden asignar, como llega de GET …/repartidores. */
export interface AsignacionDelPedido<P extends PedidoQueSeAsigna = PedidoQueSeAsigna> {
  pedido: P;
  repartidores: RepartidorQueSeAsigna[];
}

/** El campo del cuerpo de la asignación: { "repartidor": "<id_publico>" }. */
export const CAMPO_DEL_REPARTIDOR = 'repartidor';

function textoOVacio(valor: unknown): valor is string | null {
  return valor === null || typeof valor === 'string';
}

/**
 * "repartidor" y "asignable" de un pedido, leídos campo por campo: undefined si no son del contrato. Con "repartidor" en
 * null, el pedido nunca se asignó.
 */
export function leerLaAsignacionDelPedido(
  datos: Record<string, unknown>,
): Pick<PedidoQueSeAsigna, 'repartidor' | 'asignable'> | undefined {
  if (typeof datos.asignable !== 'boolean') {
    return undefined;
  }
  if (datos.repartidor === null) {
    return { repartidor: null, asignable: datos.asignable };
  }
  const repartidor = datos.repartidor;
  if (
    !esObjeto(repartidor) ||
    typeof repartidor.id_publico !== 'string' ||
    !textoOVacio(repartidor.nombre) ||
    !ASIGNACIONES.includes(repartidor.asignacion as EstadoDeLaAsignacion) ||
    !textoOVacio(repartidor.motivo)
  ) {
    return undefined;
  }
  return {
    repartidor: {
      id_publico: repartidor.id_publico,
      nombre: repartidor.nombre,
      asignacion: repartidor.asignacion as EstadoDeLaAsignacion,
      motivo: repartidor.motivo,
    },
    asignable: datos.asignable,
  };
}

/** Un repartidor de la lista, leído campo por campo; null si no es del contrato. */
function leerRepartidor(valor: unknown): RepartidorQueSeAsigna | null {
  if (
    !esObjeto(valor) ||
    typeof valor.id_publico !== 'string' ||
    !textoOVacio(valor.nombre) ||
    typeof valor.tipo_vehiculo !== 'string' ||
    !textoOVacio(valor.lavanderia)
  ) {
    return null;
  }
  return {
    id_publico: valor.id_publico,
    nombre: valor.nombre,
    tipo_vehiculo: valor.tipo_vehiculo,
    lavanderia: valor.lavanderia,
  };
}

/**
 * La respuesta de GET …/repartidores, con el pedido leído por la función de su módulo; null si algo no es del contrato.
 */
export function leerLaAsignacion<P extends PedidoQueSeAsigna>(
  datos: unknown,
  leerPedido: (valor: unknown) => P | null,
): AsignacionDelPedido<P> | null {
  if (!esObjeto(datos) || !Array.isArray(datos.repartidores)) {
    return null;
  }
  const pedido = leerPedido(datos.pedido);
  const repartidores = datos.repartidores.map(leerRepartidor);
  if (!pedido || !repartidores.every((repartidor) => repartidor !== null)) {
    return null;
  }
  return { pedido, repartidores: repartidores as RepartidorQueSeAsigna[] };
}

/** Si el pedido tiene a alguien que lo lleva o que todavía no responde: asignarlo a otro es reasignarlo. */
export function tieneRepartidor(pedido: Pick<PedidoQueSeAsigna, 'repartidor'>): boolean {
  return pedido.repartidor !== null && pedido.repartidor.asignacion !== 'rechazado';
}
