// Cómo se ve cada uno de los cinco estados en el seguimiento (estados-E02 y E24), según el pedido que dio el servidor.
// La app ubica el estado actual en la lista de los cinco por estado.codigo: los anteriores están cumplidos y los
// siguientes, pendientes (design.md de estados-del-pedido, "Contrato de la API"). Con estado.visible_usuario en false
// (por_pagar), el pedido todavía no entra al flujo y ningún paso es el actual.
//
// Un estado visible que no es ninguno de los cinco tampoco tiene paso actual: la app no nombra un estado fuera de los
// cinco (estados-E02). Qué ve el usuario con "En proceso de entrega" lo decide estados-E12, bloqueado (DD-022, DD-011).
//
// Lo que ya ocurrió nunca dice "Pendiente": un estado al que el pedido llegó, con su hora, cuenta como cumplido aunque
// el pedido ya esté fuera de los cinco. El pedido cancelado (estados-E20) muestra solo los estados que sí ocurrieron y,
// al final, "Cancelado" con su hora, como el estado en que quedó; los que ya no van a ocurrir no aparecen (D4 de la
// prueba como cliente nuevo del 2026-12-15; design.md de estados-del-pedido, decisión del 2026-12-15).
//
// Cada hora lleva su día cuando no es hoy en la plaza: "Ayer, 01:45" o "14 de diciembre, 01:45" (D3 de la misma
// prueba: "Confirmado 01:45" de ayer parecía una hora futura).
import { diaSiguiente } from '../agenda/fechas';
import { MESES } from '../perfil/textos';
import { CANCELADO, type PedidoEnSeguimiento } from './api';

/** cumplido: el pedido ya pasó por él; actual: está en él; pendiente: todavía no llega. */
export type Situacion = 'cumplido' | 'actual' | 'pendiente';

/** Un estado del seguimiento como se pinta. */
export interface PasoALaVista {
  codigo: string;
  /** Uno de los cinco nombres, como lo da el servidor en seguimiento. */
  nombre: string;
  situacion: Situacion;
  /**
   * Cuándo llegó el pedido a él, en la hora de la plaza: "10:05" si fue hoy, "Ayer, 10:05" o "3 de diciembre, 10:05";
   * null en los pendientes (estados-E24).
   */
  hora: string | null;
}

type PedidoALaVista = Pick<PedidoEnSeguimiento, 'estado' | 'seguimiento'> &
  Partial<Pick<PedidoEnSeguimiento, 'cancelado_en'>>;

/**
 * Los cinco estados del pedido, en el orden en que llegan, cada uno con su situación y su hora; el cancelado, solo los
 * que ocurrieron y "Cancelado" al final. `ahora` dice qué día es hoy, para la fecha de cada hora.
 */
export function pasosALaVista(
  { estado, seguimiento, cancelado_en: canceladoEn = null }: PedidoALaVista,
  ahora: Date = new Date(),
): PasoALaVista[] {
  const cuando = (instante: string | null) => (instante === null ? null : cuandoEnLaPlaza(instante, ahora));
  if (estado.codigo === CANCELADO) {
    const ocurridos = seguimiento.filter((paso) => paso.ocurrido_en !== null);
    // El desfase de la plaza, del primero que lo traiga: cancelado_en llega en UTC.
    const desfase = ocurridos
      .map((paso) => desfaseEnMinutos(paso.ocurrido_en as string))
      .find((minutos): minutos is number => minutos !== null);
    const canceladoEnLaPlaza = canceladoEn === null || desfase === undefined ? null : enElDesfase(canceladoEn, desfase);
    return [
      ...ocurridos.map(({ codigo, nombre, ocurrido_en: ocurridoEn }): PasoALaVista => ({
        codigo,
        nombre,
        situacion: 'cumplido',
        hora: cuando(ocurridoEn),
      })),
      { codigo: CANCELADO, nombre: estado.nombre, situacion: 'actual', hora: cuando(canceladoEnLaPlaza) },
    ];
  }
  const actual = estado.visible_usuario ? seguimiento.findIndex((paso) => paso.codigo === estado.codigo) : -1;
  return seguimiento.map(({ codigo, nombre, ocurrido_en: ocurridoEn }, indice) => {
    const situacion = situacionDelPaso(indice, actual, ocurridoEn !== null);
    const hora = situacion === 'pendiente' ? null : cuando(ocurridoEn);
    return { codigo, nombre, situacion, hora };
  });
}

function situacionDelPaso(indice: number, actual: number, ocurrio: boolean): Situacion {
  if (indice === actual) {
    return 'actual';
  }
  // Lo que ya pasó no está pendiente, aunque el pedido haya salido de los cinco.
  return (actual !== -1 && indice < actual) || ocurrio ? 'cumplido' : 'pendiente';
}

// El desfase al final de un instante ISO 8601: "Z", "-06:00" o "+0900".
const DESFASE = /(Z|([+-])(\d{2}):?(\d{2}))$/;
const UN_MINUTO_EN_MILISEGUNDOS = 60_000;

/** El desfase de un instante, en minutos al este de UTC; null si no lo trae. */
function desfaseEnMinutos(instante: string): number | null {
  const partes = DESFASE.exec(instante);
  if (!partes) {
    return null;
  }
  if (partes[1] === 'Z') {
    return 0;
  }
  const minutos = Number(partes[3]) * 60 + Number(partes[4]);
  return partes[2] === '-' ? -minutos : minutos;
}

/** "AAAA-MM-DDTHH:MM" del momento `milisegundos`, en el desfase dado. */
function fechaYHoraEn(milisegundos: number, desfase: number): string {
  return new Date(milisegundos + desfase * UN_MINUTO_EN_MILISEGUNDOS).toISOString().slice(0, 'AAAA-MM-DDTHH:MM'.length);
}

/** Un instante, como "2026-12-03T16:00:00Z", escrito en el desfase de la plaza: "2026-12-03T10:00:00-06:00". */
function enElDesfase(instante: string, desfase: number): string | null {
  const milisegundos = Date.parse(instante);
  if (Number.isNaN(milisegundos)) {
    return null;
  }
  const signo = desfase < 0 ? '-' : '+';
  const horas = String(Math.floor(Math.abs(desfase) / 60)).padStart(2, '0');
  const minutos = String(Math.abs(desfase) % 60).padStart(2, '0');
  return `${fechaYHoraEn(milisegundos, desfase)}:00${signo}${horas}:${minutos}`;
}

/**
 * Cuándo, en la hora de la plaza, tal como viene en el texto: "10:05" si es de hoy en la plaza, "Ayer, 10:05" si es de
 * ayer y "3 de diciembre, 10:05" si es de antes. Hoy es el día de `ahora` con el desfase del mismo instante: la app no
 * pasa la hora a la del teléfono (estados-E24).
 */
export function cuandoEnLaPlaza(instante: string, ahora: Date = new Date()): string {
  const hora = horaDeLaPlaza(instante);
  const fecha = instante.slice(0, 'AAAA-MM-DD'.length);
  const desfase = desfaseEnMinutos(instante);
  if (desfase === null) {
    return hora;
  }
  const hoy = fechaYHoraEn(ahora.getTime(), desfase).slice(0, 'AAAA-MM-DD'.length);
  if (fecha === hoy) {
    return hora;
  }
  if (diaSiguiente(fecha) === hoy) {
    return `Ayer, ${hora}`;
  }
  const [, mes, dia] = fecha.split('-').map(Number);
  return `${dia} de ${MESES[mes - 1]}, ${hora}`;
}

/**
 * La hora de un instante ISO 8601 tal como viene en el texto, "10:05" de "2026-12-03T10:05:00-06:00": el servidor ya la
 * da en la hora de la plaza, y la app no la pasa a la del teléfono (estados-E24).
 */
export function horaDeLaPlaza(instante: string): string {
  return instante.slice('AAAA-MM-DDT'.length, 'AAAA-MM-DDTHH:MM'.length);
}
