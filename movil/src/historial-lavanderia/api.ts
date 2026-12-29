// La API del historial y de las estadísticas de la lavandería, el Módulo B (openspec/changes/historial-de-la-lavanderia,
// "Contrato de la API"; el mismo contrato del comentario de
// servidor/app/Http/Controllers/Api/HistorialDeLaLavanderiaController.php). Las dos rutas van con la sesión de una cuenta
// de socio lavandería, y el servidor solo cuenta los pedidos de sus lavanderías y de su plaza (historial-lavanderia-E02 y
// E06). Como las demás consultas, nunca lanza: devuelve un Resultado.
//
// Con la calificación que recibió cada pedido y el promedio (historial-lavanderia-E04 y E08): el usuario califica a la
// lavandería y al repartidor (C-200, que respondió DD-052; M12 de la auditoría del 2026-12-07, C-263). Con el monto de
// cada pedido y el ingreso total (historial-lavanderia-E03 y E07): lo cobrado del lavado sin el envío, la comisión de la
// plataforma con el porcentaje congelado al pagarse y lo que le queda a la lavandería, con la regla de
// servidor/app/Comisiones/ComisionesDeLosPedidos.php (lecturas provisionales de DD-020 y DD-013).
import { pedir, type Resultado } from '../configuracion/api';
import { esObjeto } from '../configuracion/lectura';

/** El contrato con el servidor, en un solo lugar para ajustarlo. */
export const CONTRATO_DEL_HISTORIAL_DE_LA_LAVANDERIA = {
  /** GET: { "<lista>": PedidoEntregado[] }, de la entrega más reciente a la más antigua, sin paginación. */
  historial: 'lavanderia/historial',
  lista: 'pedidos',
  /**
   * GET: { "pedidos_del_dia": n, "pedidos_de_la_semana": n, "calificacion_promedio", "numero_de_calificaciones",
   * "ingreso_total": "1250.00", "comision_total": "250.00", "ingreso_neto": "1000.00" }.
   */
  estadisticas: 'lavanderia/estadisticas',
} as const;

/** Un pedido completado de la lavandería: el que llegó a Entregado (design.md del cambio, decisión 1). */
export interface PedidoEntregado {
  id_publico: string;
  folio: string;
  /** El instante del paso a Entregado, en UTC. */
  entregado_en: string;
  /** AAAA-MM-DD: ese instante en la fecha de la plaza, que se muestra tal cual, sin pasarla a la zona del teléfono. */
  fecha: string;
  /** La que le dio el usuario por ese pedido, a quien ve el historial; null si no lo calificó. */
  calificacion: CalificacionRecibida | null;
  /** El monto, solo en el historial de la lavandería (historial-lavanderia-E03); el del repartidor va en TarjetaDeEntrega. */
  monto?: MontoDelPedido;
}

/** El monto de un pedido, en pesos con dos decimales, como lo da el servidor. */
export interface MontoDelPedido {
  /** Lo cobrado del lavado, sin el envío. */
  lavado: string;
  /** El porcentaje de comisión congelado al pagarse ("20.00"); null si no regía ninguno. */
  porcentaje: string | null;
  /** La comisión de la plataforma. */
  comision: string;
  /** Lo que le queda a la lavandería. */
  neto: string;
}

/** Una calificación recibida: de 1 a 5 estrellas, con el comentario, si lo dejó; sin quién la dio. */
export interface CalificacionRecibida {
  estrellas: number;
  comentario: string | null;
}

/** El promedio de las calificaciones recibidas, de 1 a 5 con dos decimales (null sin ninguna), y cuántas son. */
export interface PromedioDeCalificaciones {
  calificacion_promedio: number | null;
  numero_de_calificaciones: number;
}

/** Los pedidos completados del día y de la semana, de lunes a domingo, en la zona horaria de la plaza, y su promedio. */
export interface EstadisticasDeLaLavanderia extends PromedioDeCalificaciones {
  pedidos_del_dia: number;
  pedidos_de_la_semana: number;
  /** De todos sus pedidos completados, en pesos: lo cobrado del lavado, la comisión y lo que le queda. */
  ingreso_total: string;
  comision_total: string;
  ingreso_neto: string;
}

const FECHA = /^\d{4}-\d{2}-\d{2}$/;

// Un monto del servidor: pesos con dos decimales, en texto ("19.80").
const MONTO = /^\d+\.\d{2}$/;

/** GET del historial de la lavandería, con la sesión (historial-lavanderia-E01). */
export async function consultarHistorialDeLaLavanderia(token: string): Promise<Resultado<PedidoEntregado[]>> {
  const { historial, lista } = CONTRATO_DEL_HISTORIAL_DE_LA_LAVANDERIA;
  const resultado = await pedir<unknown>(historial, { metodo: 'GET', token });
  if (!resultado.ok) {
    return resultado;
  }
  const filas = esObjeto(resultado.datos) ? resultado.datos[lista] : null;
  // En el historial de la lavandería, cada pedido trae su monto (historial-lavanderia-E03).
  const pedidos = Array.isArray(filas)
    ? filas.map(leerPedidoEntregado).map((pedido) => (pedido?.monto ? pedido : null))
    : null;
  // Una respuesta fuera del contrato no se pinta a medias: cuenta como falla del servidor.
  if (pedidos === null || !pedidos.every((pedido) => pedido !== null)) {
    return { ok: false, motivo: 'servidor' };
  }
  return { ok: true, datos: pedidos as PedidoEntregado[] };
}

/** GET de las estadísticas de la lavandería, con la sesión (historial-lavanderia-E05). */
export async function consultarEstadisticasDeLaLavanderia(
  token: string,
): Promise<Resultado<EstadisticasDeLaLavanderia>> {
  const resultado = await pedir<unknown>(CONTRATO_DEL_HISTORIAL_DE_LA_LAVANDERIA.estadisticas, {
    metodo: 'GET',
    token,
  });
  if (!resultado.ok) {
    return resultado;
  }
  const datos = resultado.datos;
  const promedio = leerPromedioDeCalificaciones(datos);
  if (
    !esObjeto(datos) ||
    !esConteo(datos.pedidos_del_dia) ||
    !esConteo(datos.pedidos_de_la_semana) ||
    !promedio ||
    !esMonto(datos.ingreso_total) ||
    !esMonto(datos.comision_total) ||
    !esMonto(datos.ingreso_neto)
  ) {
    return { ok: false, motivo: 'servidor' };
  }
  return {
    ok: true,
    datos: {
      pedidos_del_dia: datos.pedidos_del_dia,
      pedidos_de_la_semana: datos.pedidos_de_la_semana,
      ...promedio,
      ingreso_total: datos.ingreso_total,
      comision_total: datos.comision_total,
      ingreso_neto: datos.ingreso_neto,
    },
  };
}

/** El promedio de las calificaciones de unas estadísticas; null si no es del contrato. Lo leen también las del repartidor. */
export function leerPromedioDeCalificaciones(datos: unknown): PromedioDeCalificaciones | null {
  if (
    !esObjeto(datos) ||
    !esConteo(datos.numero_de_calificaciones) ||
    (datos.calificacion_promedio !== null && typeof datos.calificacion_promedio !== 'number')
  ) {
    return null;
  }
  return {
    calificacion_promedio: datos.calificacion_promedio as number | null,
    numero_de_calificaciones: datos.numero_de_calificaciones,
  };
}

/**
 * Un pedido entregado leído campo por campo; null si no es del contrato. Lo leen también las entregas del repartidor,
 * con la misma forma (GET /api/repartidor/historial, src/repartidor/api.ts).
 */
export function leerPedidoEntregado(datos: unknown): PedidoEntregado | null {
  if (
    !esObjeto(datos) ||
    typeof datos.id_publico !== 'string' ||
    typeof datos.folio !== 'string' ||
    typeof datos.entregado_en !== 'string' ||
    typeof datos.fecha !== 'string' ||
    !FECHA.test(datos.fecha)
  ) {
    return null;
  }
  const calificacion = datos.calificacion === null ? null : leerCalificacionRecibida(datos.calificacion);
  // Sin monto, como el del repartidor; con él, tiene que ser del contrato.
  const monto = datos.monto === undefined ? undefined : leerMonto(datos.monto);
  if (calificacion === undefined || monto === null) {
    return null;
  }
  return {
    id_publico: datos.id_publico,
    folio: datos.folio,
    entregado_en: datos.entregado_en,
    fecha: datos.fecha,
    calificacion,
    ...(monto ? { monto } : {}),
  };
}

// El monto de un pedido, o null si no es del contrato.
function leerMonto(datos: unknown): MontoDelPedido | null {
  if (
    !esObjeto(datos) ||
    !esMonto(datos.lavado) ||
    (datos.porcentaje !== null && !esMonto(datos.porcentaje)) ||
    !esMonto(datos.comision) ||
    !esMonto(datos.neto)
  ) {
    return null;
  }
  return { lavado: datos.lavado, porcentaje: datos.porcentaje as string | null, comision: datos.comision, neto: datos.neto };
}

function esMonto(valor: unknown): valor is string {
  return typeof valor === 'string' && MONTO.test(valor);
}

// La calificación de un pedido, o undefined si no es del contrato.
function leerCalificacionRecibida(datos: unknown): CalificacionRecibida | undefined {
  if (
    !esObjeto(datos) ||
    typeof datos.estrellas !== 'number' ||
    !Number.isInteger(datos.estrellas) ||
    datos.estrellas < 1 ||
    datos.estrellas > 5 ||
    (datos.comentario !== null && typeof datos.comentario !== 'string')
  ) {
    return undefined;
  }
  return { estrellas: datos.estrellas, comentario: datos.comentario as string | null };
}

// Un conteo: un número entero, cero o más.
function esConteo(valor: unknown): valor is number {
  return typeof valor === 'number' && Number.isInteger(valor) && valor >= 0;
}
