// La consulta de "Mis pedidos" (openspec/changes/historial-y-calificacion, historial-E01, E03 y E04): la lista de los
// pedidos del usuario, con el token de la sesión, y, si hay filtro, solo los de un rango de días. El servidor solo
// entrega los del usuario (historial-E02): los confirmados, con su folio, y los que esperan su pago, sin folio y con el
// pago que esperan, para pagarlos desde la lista (pago-E31). Cada pedido trae lo que pinta la lista: el folio, la fecha,
// la lavandería, el estado y su calificación del servicio, si ya la tiene (historial-E06), el repartidor que lo
// entregó, si hay a quién calificar (historial-E11 y E16), y si se puede repetir (historial-E05 y E23). Y las dos
// calificaciones de un pedido, cada una de 1 a 5 estrellas con un comentario opcional: la del servicio (historial-E06 a
// E08) y la del repartidor (historial-E14; C-200), con el "Contrato de la API: la calificación" de
// openspec/changes/historial-y-calificacion/design.md. Como las demás consultas, nunca lanza: devuelve un Resultado.
import { pedir, pedirConEstado, type Falla, type Resultado } from '../configuracion/api';
import { esObjeto } from '../configuracion/lectura';
import { CANCELADO, leerEstado, leerPaso, RECHAZADO, type EstadoDelPedido, type PasoDelSeguimiento } from '../estados/api';
import { leerPorPagar, type PagoPorHacer } from '../pago/porPagar';

/**
 * El contrato de la consulta con el servidor, en un solo lugar para ajustarlo: GET <ruta>?<desde>=AAAA-MM-DD&<hasta>=
 * AAAA-MM-DD, con la sesión, que contesta { "<clave>": PedidoDelHistorial[] }, del más reciente al más antiguo. Las dos
 * fechas son opcionales y los dos días entran; una fecha que el servidor no acepta responde 422 con errors.<desde> o
 * errors.<hasta>.
 */
export const CONTRATO_DEL_HISTORIAL = {
  ruta: 'pedidos',
  clave: 'pedidos',
  // Los cinco estados del contrato, en orden, una sola vez para toda la lista: { "codigo", "nombre" } (historial-E24).
  seguimiento: 'seguimiento',
  desde: 'desde',
  hasta: 'hasta',
  // POST <ruta>/<id_publico>/<calificacion>, con { estrellas, comentario }; responde { "<calificacion>": … } con 201.
  calificacion: 'calificacion',
  // La del repartidor que entregó el pedido: POST <ruta>/<id_publico>/<calificacionDelRepartidor>, con el mismo cuerpo y
  // la misma respuesta (C-200; historial-E14).
  calificacionDelRepartidor: 'calificacion-del-repartidor',
  estrellas: 'estrellas',
  comentario: 'comentario',
} as const;

/** Las estrellas van de 1 a 5 (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #14). */
export const ESTRELLAS_DE_LA_CALIFICACION = [1, 2, 3, 4, 5] as const;

/** Una calificación del pedido, del servicio o del repartidor: sus estrellas y su comentario, o null si no lo tiene. */
export interface CalificacionDelPedido {
  estrellas: number;
  comentario: string | null;
}

/**
 * A quién califica el usuario (C-200, que responde DD-052): el servicio, que el servidor guarda como calificación de la
 * lavandería del pedido (historial-E12), y el repartidor que se lo entregó (historial-E14). En este orden los pide la
 * pantalla.
 */
export const CALIFICADOS = ['servicio', 'repartidor'] as const;
export type Calificado = (typeof CALIFICADOS)[number];

// El estado en que el pedido se puede calificar, en la lectura provisional de BR-25 (design.md, decisión 6).
const ENTREGADO = 'entregado';

/** Un rango de días de la plaza, AAAA-MM-DD, los dos incluidos (historial-E03). */
export interface RangoDeFechas {
  desde: string;
  hasta: string;
}

/** Un pedido de la lista, con los nombres de campo del servidor. */
export interface PedidoDelHistorial {
  id_publico: string;
  /** Vacío mientras espera su pago. */
  folio: string | null;
  /** AAAA-MM-DD: la fecha de la recolección en la hora de la plaza, que se muestra tal cual, sin pasarla a otra zona. */
  fecha: string;
  lavanderia: { id_publico: string; nombre: string };
  /** Con visible_usuario en false, la app no lo nombra. */
  estado: EstadoDelPedido;
  /** Los cinco estados, para su barra de avance (historial-E24); vacío si el servidor no los manda. */
  seguimiento: PasoDelSeguimiento[];
  /** null mientras no se califica (historial-E06). Un servidor que todavía no lo manda cuenta como sin calificar. */
  calificacion: CalificacionDelPedido | null;
  /** El pago que espera, si espera uno (pago-E31); null si ya se pagó o el servidor no lo manda. */
  por_pagar: PagoPorHacer | null;
  /**
   * El repartidor que entregó el pedido, con su calificación si ya la hizo (historial-E11 y E14); null si no hay
   * repartidor que calificar (historial-E16). Del repartidor no llega ningún otro dato. Un servidor que todavía no lo
   * manda cuenta como sin repartidor.
   */
  repartidor: { calificacion: CalificacionDelPedido | null } | null;
  /**
   * Si su dueño lo puede repetir (historial-E05 y E23): lo decide el servidor, que lo ofrece en un pedido que ya terminó.
   * Un servidor que no lo manda cuenta como que no.
   */
  se_puede_repetir: boolean;
}

/**
 * Lo que falta calificar del pedido, en el orden de la pantalla: nada si no está Entregado; el servicio, si no lo
 * calificó; y el repartidor que lo entregó, si lo tiene y no lo calificó (historial-E11, E15 y E16).
 */
export function porCalificar({ estado, calificacion, repartidor }: PedidoDelHistorial): Calificado[] {
  if (estado.codigo !== ENTREGADO) {
    return [];
  }
  const falta: Calificado[] = [];
  if (calificacion === null) {
    falta.push('servicio');
  }
  if (repartidor !== null && repartidor.calificacion === null) {
    falta.push('repartidor');
  }
  return falta;
}

const FECHA = /^\d{4}-\d{2}-\d{2}$/;

/** GET de la lista de pedidos del usuario, con la sesión (historial-E01); con un rango, solo los de esos días (E03). */
export async function consultarHistorial(
  token: string,
  rango: RangoDeFechas | null = null,
): Promise<Resultado<PedidoDelHistorial[]>> {
  const { ruta, clave, seguimiento, desde, hasta } = CONTRATO_DEL_HISTORIAL;
  const consulta = rango
    ? `?${desde}=${encodeURIComponent(rango.desde)}&${hasta}=${encodeURIComponent(rango.hasta)}`
    : '';
  const resultado = await pedir<unknown>(`${ruta}${consulta}`, { metodo: 'GET', token });
  if (!resultado.ok) {
    return resultado;
  }
  const filas = esObjeto(resultado.datos) ? resultado.datos[clave] : null;
  const losCinco = leerLosCinco(esObjeto(resultado.datos) ? resultado.datos[seguimiento] : null);
  const pedidos = Array.isArray(filas) ? filas.map((fila) => leerPedido(fila, losCinco)) : null;
  // Una respuesta fuera del contrato no se pinta a medias: cuenta como falla del servidor.
  if (pedidos === null || !pedidos.every((pedido) => pedido !== null)) {
    return { ok: false, motivo: 'servidor' };
  }
  return { ok: true, datos: pedidos as PedidoDelHistorial[] };
}

// Los cinco sin su hora, que solo da el seguimiento de cada pedido. Si no llegan bien, la lista va sin barra.
function leerLosCinco(datos: unknown): PasoDelSeguimiento[] {
  const pasos = Array.isArray(datos)
    ? datos.map((paso) => leerPaso(esObjeto(paso) ? { ...paso, ocurrido_en: null } : paso))
    : [];
  return pasos.every((paso) => paso !== null) ? (pasos as PasoDelSeguimiento[]) : [];
}

/** Si el pedido está en curso: confirmado y todavía sin entregarse, cancelarse ni rechazarse. */
export function estaEnCurso({ estado }: Pick<PedidoDelHistorial, 'estado'>): boolean {
  return estado.visible_usuario && ![ENTREGADO, CANCELADO, RECHAZADO].includes(estado.codigo);
}

function leerPedido(datos: unknown, seguimiento: PasoDelSeguimiento[]): PedidoDelHistorial | null {
  if (
    !esObjeto(datos) ||
    typeof datos.id_publico !== 'string' ||
    !(datos.folio === null || typeof datos.folio === 'string') ||
    typeof datos.fecha !== 'string' ||
    !FECHA.test(datos.fecha) ||
    !esObjeto(datos.lavanderia) ||
    typeof datos.lavanderia.id_publico !== 'string' ||
    typeof datos.lavanderia.nombre !== 'string'
  ) {
    return null;
  }
  const estado = leerEstado(datos.estado);
  const calificacion = datos.calificacion === undefined ? null : leerCalificacion(datos.calificacion);
  const repartidor = datos.repartidor === undefined ? null : leerRepartidor(datos.repartidor);
  if (!estado || calificacion === undefined || repartidor === undefined) {
    return null;
  }
  return {
    id_publico: datos.id_publico,
    folio: datos.folio,
    fecha: datos.fecha,
    lavanderia: { id_publico: datos.lavanderia.id_publico, nombre: datos.lavanderia.nombre },
    estado,
    seguimiento,
    calificacion,
    por_pagar: leerPorPagar(datos.por_pagar),
    repartidor,
    se_puede_repetir: datos.se_puede_repetir === true,
  };
}

/** El repartidor del pedido leído campo por campo: null si no hay a quién calificar, undefined si no es del contrato. */
function leerRepartidor(datos: unknown): PedidoDelHistorial['repartidor'] | undefined {
  if (datos === null) {
    return null;
  }
  const calificacion = esObjeto(datos) ? leerCalificacion(datos.calificacion) : undefined;
  return calificacion === undefined ? undefined : { calificacion };
}

/** La calificación leída campo por campo: null si no la tiene, undefined si no es del contrato. */
function leerCalificacion(datos: unknown): CalificacionDelPedido | null | undefined {
  if (datos === null) {
    return null;
  }
  if (
    !esObjeto(datos) ||
    !ESTRELLAS_DE_LA_CALIFICACION.includes(datos.estrellas as (typeof ESTRELLAS_DE_LA_CALIFICACION)[number]) ||
    (datos.comentario !== null && typeof datos.comentario !== 'string')
  ) {
    return undefined;
  }
  return { estrellas: datos.estrellas as number, comentario: datos.comentario };
}

/** Lo que la app manda al calificar: las estrellas y el comentario tal como se escribió, o null sin comentario. */
export interface SolicitudDeCalificacion {
  estrellas: number;
  comentario: string | null;
}

/**
 * Por qué no se guardó la calificación. Además de las fallas generales (con 422, el error de cada campo): el pedido no
 * existe o es de otra cuenta (404), o el servidor no la acepta y lo dice con un mensaje para la persona (409: todavía no
 * se puede calificar o ya está calificado, la lectura provisional de BR-25; y, la del repartidor, si el pedido no tiene
 * repartidor que calificar).
 */
export type FallaAlCalificar =
  | Falla
  | { ok: false; motivo: 'no-encontrado' }
  | { ok: false; motivo: 'no-se-puede'; mensaje: string };

/**
 * POST de una calificación de un pedido de la cuenta, con la sesión: la del servicio (historial-E06 a E08) o la del
 * repartidor que lo entregó (historial-E14). Las dos responden igual.
 */
export async function calificarPedido(
  token: string,
  idPublico: string,
  solicitud: SolicitudDeCalificacion,
  calificado: Calificado = 'servicio',
): Promise<{ ok: true; datos: CalificacionDelPedido } | FallaAlCalificar> {
  const { ruta, calificacion: clave, calificacionDelRepartidor } = CONTRATO_DEL_HISTORIAL;
  const destino = calificado === 'servicio' ? clave : calificacionDelRepartidor;
  const { resultado, estado } = await pedirConEstado<unknown>(
    `${ruta}/${encodeURIComponent(idPublico)}/${destino}`,
    { metodo: 'POST', token, cuerpo: solicitud },
  );
  if (!resultado.ok) {
    if (estado === 404) {
      return { ok: false, motivo: 'no-encontrado' };
    }
    if (estado === 409 && resultado.motivo === 'servidor' && resultado.mensaje) {
      return { ok: false, motivo: 'no-se-puede', mensaje: resultado.mensaje };
    }
    return resultado;
  }
  const guardada = esObjeto(resultado.datos) ? leerCalificacion(resultado.datos[clave]) : undefined;
  return guardada ? { ok: true, datos: guardada } : { ok: false, motivo: 'servidor' };
}
