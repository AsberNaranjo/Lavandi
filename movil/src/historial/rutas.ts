// Las rutas de "Mis pedidos" (ADR-0017): la lista (historial-E01), el seguimiento de cada pedido, que ya existe
// (estados-del-pedido, estados-E02), y la calificación de un pedido entregado (historial-E06 a E08 y E11).
import type { Href } from 'expo-router';

import { CALIFICADOS, porCalificar, type Calificado, type PedidoDelHistorial } from './api';

export const RUTA_DEL_HISTORIAL: Href = '/pedidos';

/** El seguimiento de un pedido, por su id_publico. */
export function rutaDelSeguimiento(idPublico: string): Href {
  return { pathname: '/pedido/seguimiento/[id]', params: { id: idPublico } };
}

/**
 * La calificación de un pedido, por su id_publico. Lleva su folio y el nombre de su lavandería, como los tiene la lista,
 * para decir qué pedido se califica sin volver a pedirlo, y lo que falta calificar: el servicio, el repartidor o los
 * dos (historial-E11).
 */
export function rutaDeLaCalificacion(pedido: PedidoDelHistorial): Href {
  const { id_publico, folio, lavanderia } = pedido;
  return {
    pathname: '/pedido/calificacion/[id]',
    params: { id: id_publico, folio, lavanderia: lavanderia.nombre, calificar: porCalificar(pedido).join(',') },
  };
}

/**
 * Lo que califica la pantalla, del parámetro "calificar" de su ruta, en el orden de la pantalla. Sin él, o sin nada que
 * se entienda, solo el servicio, como antes de C-200.
 */
export function calificadosDeLaRuta(parametro: string | string[] | undefined): Calificado[] {
  const pedidos = (Array.isArray(parametro) ? parametro.join(',') : (parametro ?? '')).split(',');
  const calificados = CALIFICADOS.filter((calificado) => pedidos.includes(calificado));
  return calificados.length > 0 ? calificados : ['servicio'];
}
