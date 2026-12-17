// Los textos del historial y de las estadísticas de la lavandería (openspec/changes/historial-de-la-lavanderia), juntos
// para revisarlos en un solo lugar. Los títulos son los de las imágenes b04-historial y b05-estadisticas de la Propuesta
// 04. Con la calificación recibida (C-200; M12 de la auditoría del 2026-12-07), que usan también el historial y las
// estadísticas del repartidor. Con el monto de cada pedido y el ingreso total de la lavandería (historial-lavanderia-E03
// y E07), que el repartidor no lleva (DD-019).
import { fechaEnTexto } from '../agenda/textos';
import { montoEnTexto } from '../pedido/kilos';
import { pedidoConFolio } from '../estados/textos';
import { SIN_CALIFICACIONES } from '../piezas/RankingConSemaforo';
import type { CalificacionRecibida, MontoDelPedido, PedidoEntregado } from './api';

export const TEXTOS_DEL_HISTORIAL_DE_LA_LAVANDERIA = {
  // El historial (historial-lavanderia-E01).
  historial: 'Historial de pedidos',
  cargandoElHistorial: 'Cargando tu historial…',
  // Sin escenario propio: el historial vacío, con un mensaje neutro, como "Mis pedidos".
  sinEntregados: 'Todavía no tienes pedidos entregados.',
  // Las estadísticas (historial-lavanderia-E05): completado es Entregado (design.md, decisión 2).
  estadisticas: 'Estadísticas',
  cargandoLasEstadisticas: 'Cargando tus estadísticas…',
  pedidosDelDia: 'Pedidos completados hoy',
  pedidosDeLaSemana: 'Pedidos completados esta semana',
  // "Del día" y "de la semana" se cuentan en la hora de la plaza, de lunes a domingo (design.md, decisión 3).
  laSemana: 'La semana va de lunes a domingo.',
  // La calificación (historial-lavanderia-E04 y E08; repartidor-E27).
  calificacionPromedio: 'Calificación promedio',
  sinCalificar: 'Sin calificar',
  sinCalificaciones: SIN_CALIFICACIONES,
  // El ingreso total, de todos sus pedidos completados (historial-lavanderia-E07).
  ingresoTotal: 'Ingreso total (cobrado)',
  comisionTotal: 'Comisión de la plataforma',
  ingresoNeto: 'Lo que te queda',
  delIngreso: 'El ingreso es de todos tus pedidos entregados, sin el envío.',
} as const;

/** "Cobrado: $99.00", lo cobrado del lavado de un pedido (historial-lavanderia-E03). */
export function cobradoEnTexto({ lavado }: MontoDelPedido): string {
  return `Cobrado: ${montoEnTexto(lavado) ?? lavado}`;
}

/** "Comisión de 20 %: $19.80. Te quedan $79.20"; sin porcentaje, "Sin comisión. Te quedan $99.00". */
export function comisionEnTexto({ porcentaje, comision, neto }: MontoDelPedido): string {
  const teQuedan = `Te quedan ${montoEnTexto(neto) ?? neto}`;
  return porcentaje === null
    ? `Sin comisión. ${teQuedan}`
    : `Comisión de ${Number(porcentaje)} %: ${montoEnTexto(comision) ?? comision}. ${teQuedan}`;
}

/** Un monto del servidor como se lee en la app: "$1,250.00". */
export function pesosDelServidor(monto: string): string {
  return montoEnTexto(monto) ?? monto;
}

/** "Calificación: 4 de 5", la de un pedido del historial; sin ella, "Sin calificar". */
export function calificacionRecibidaEnTexto(calificacion: CalificacionRecibida | null): string {
  return calificacion
    ? `Calificación: ${calificacion.estrellas} de 5`
    : TEXTOS_DEL_HISTORIAL_DE_LA_LAVANDERIA.sinCalificar;
}

/** "4.33 de 5", el promedio que da el servidor tal cual; sin calificaciones, "Sin calificaciones". */
export function promedioEnTexto(promedio: number | null): string {
  return promedio === null ? TEXTOS_DEL_HISTORIAL_DE_LA_LAVANDERIA.sinCalificaciones : `${promedio} de 5`;
}

/** "Entregado el jueves 3 de diciembre": la fecha de la plaza que da el servidor, sin pasarla a la zona del teléfono. */
export function entregadoEl(fecha: string): string {
  return `Entregado el ${fechaEnTexto(fecha)}`;
}

/**
 * Lo que lee el lector de pantalla en cada pedido, todo junto: "Pedido 7KQ2M9XA, entregado el jueves 3 de diciembre.
 * Calificación: 4 de 5. La ropa llegó limpia."
 */
export function pedidoEntregadoParaLeer({ folio, fecha, calificacion, monto }: PedidoEntregado): string {
  return [
    `${pedidoConFolio(folio)}, entregado el ${fechaEnTexto(fecha)}.`,
    monto ? `${cobradoEnTexto(monto)}. ${comisionEnTexto(monto)}.` : null,
    `${calificacionRecibidaEnTexto(calificacion)}.`,
    calificacion?.comentario ?? null,
  ]
    .filter(Boolean)
    .join(' ');
}
