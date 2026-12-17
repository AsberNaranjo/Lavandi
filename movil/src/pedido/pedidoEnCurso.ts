// El pedido en curso (openspec/changes/perfil-de-lavanderia, perfil-lavanderia-E12; openspec/changes/
// agenda-de-recoleccion, agenda-E08): la lavandería elegida, el tipo de servicio con los kilos que la persona calcula
// que lleva (C-296; confirmacion-E16) y la ventana de recolección, guardados en el teléfono para los pasos siguientes.
// Vive en la memoria de la app hasta el resumen; el servidor no guarda borradores (design.md de perfil-de-lavanderia,
// decisión 5). Un solo tipo de servicio por pedido mientras DD-098 siga abierta. Las pantallas lo leen con
// usePedidoEnCurso().
//
// También lleva las direcciones que la persona agrega durante el pedido (openspec/changes/direcciones, direcciones-E01
// y E04): la dirección nueva las deja aquí y el paso de la dirección las muestra para elegirlas. Una que no es favorita
// solo vive en este pedido (direcciones-E08). Y la recogida y la entrega que el servidor aceptó para la lavandería, que
// viajan hasta el resumen (direcciones-E09 y E10); el servidor las copia al pedido al crearlo (resumen-y-confirmacion).
//
// Al aceptar el resumen (openspec/changes/resumen-y-confirmacion, confirmacion-E05 y E07), lleva el id_publico del
// pedido que creó el servidor, para pagarlo sin crear otro. Si el servidor rechaza la ventana o una dirección
// (confirmacion-E08 y E15), lleva el rechazo para que lo diga el paso al que regresa la app; lo demás del pedido queda
// intacto.
//
// Un pedido que se repite desde "Mis pedidos" (historial-E05 e historial-E19 a E23) empieza con lo que se copió del
// original y con lo que ya no se pudo copiar, para avisarlo en el paso donde se elige otra vez (repetirPedido()).
//
// La solicitud que manda el resumen sale de aquí (solicitudDelPedido()), con su clave de envío (claveDelEnvio()): la
// misma mientras el resumen no cambie, otra si cambia o si empieza otro pedido (confirmacion-E21; hallazgo I4). Con
// ella, la respuesta tardía de "Confirmar y pagar" solo se guarda si el resumen sigue siendo el que se mandó
// (guardarPedidoCreado(); hallazgo I2 de la auditoría del 2026-12-09).
import { useSyncExternalStore } from 'react';

import type { Ventana } from '../agenda/api';
import { claveDeEnvioNueva, huellaDelTexto } from '../configuracion/claveDeEnvio';
import type { Direccion, Rechazo } from '../direcciones/api';
import type { CodigoDeServicio, PerfilDeLavanderia } from '../perfil/api';
import type { SolicitudDePedido } from './api';
import { ajustarKilos, KILOS_POR_OMISION, type LimitesDeKilos } from './kilos';
import { GRUPO_POR_SERVICIO, type PrendaElegida } from './prendas';
import type { PorQueYaNoSirve, PrendaQueYaNoEsta, RepeticionDelPedido } from './repeticion';

/**
 * La lavandería del pedido, con los servicios que ofrece para elegir uno (perfil-lavanderia-E11) y, si el servidor los
 * dio, los límites de los kilos (confirmacion-E16).
 */
export type LavanderiaDelPedido = Pick<PerfilDeLavanderia, 'id_publico' | 'nombre' | 'servicios'> &
  Partial<Pick<PerfilDeLavanderia, 'kilos' | 'monto_minimo'>>;

export interface PedidoEnCurso {
  lavanderia: LavanderiaDelPedido;
  /** El tipo elegido, o null mientras no se elige (perfil-lavanderia-E13). */
  servicio: CodigoDeServicio | null;
  /**
   * Los kilos aproximados de otras prendas, las que no están en la libreta (C-296 y C-298; confirmacion-E16), elegidos
   * con el servicio: 0 si no lleva otras, o null mientras no se elige el servicio. Un pedido que se repite sin servicio
   * (historial-E19) trae aquí los del original, para cuando se elija.
   */
  kilos: number | null;
  /** Las prendas de la libreta que agregó y cuántas piezas de cada una (C-298 y C-299), del grupo de su servicio. */
  prendas: PrendaElegida[];
  /**
   * La ventana de recolección elegida, con su fecha, tal como la dio el servidor (agenda-E08), o null mientras no se
   * elige. El pedido manda de vuelta su inicio y su fin sin cambiarlos: el servidor los valida igual (agenda-E09).
   */
  ventana: Ventana | null;
  /** Las direcciones que la persona agregó en este pedido, de la más antigua a la más reciente. Sin ninguna, no está. */
  agregadas?: DireccionAgregada[];
  /** La dirección de recogida que aceptó el servidor (direcciones-E09 a E11). Sin elegir, no está. */
  recogida?: Direccion;
  /** La de entrega: la misma de la recogida o la otra que eligió (direcciones-E09 y E10). Sin elegir, no está. */
  entrega?: Direccion;
  /**
   * El id_publico del pedido que el servidor creó al aceptar el resumen, en el estado previo al pago (confirmacion-E05
   * y E07). Cambiar el servicio, las prendas, los kilos, la ventana o las direcciones lo quita: ese pedido ya no es el del
   * resumen.
   */
  creado?: string;
  /** La ventana que el servidor rechazó al aceptar el resumen, con su motivo (confirmacion-E08). */
  ventanaRechazada?: VentanaRechazada;
  /** La recogida o la entrega que el servidor rechazó al aceptar el resumen, con su motivo (confirmacion-E08 y E15). */
  direccionesRechazadas?: Partial<Record<ParaQueEsLaDireccion, DireccionRechazada>>;
  /** Si repite un pedido de "Mis pedidos", de cuál y lo que ya no se pudo copiar (historial-E05 y E19 a E21). */
  repeticion?: Repeticion;
}

/** Lo que el pedido en curso recuerda del pedido que repite, para decirlo en cada paso. */
export interface Repeticion {
  /** El folio del pedido que repite. */
  folio: string | null;
  /** Las prendas que salieron del catálogo y no se copiaron (historial-E19). */
  prendasQueYaNoEstan: PrendaQueYaNoEsta[];
  /** El nombre del servicio del pedido, si la lavandería ya no lo ofrece: la persona elige otro (historial-E19). */
  servicioQueYaNoSeOfrece: string | null;
  /** La recogida o la entrega que ya no sirve para la lavandería, con su motivo: la persona elige otra (historial-E20). */
  direccionesQueYaNoSirven: Partial<Record<ParaQueEsLaDireccion, PorQueYaNoSirve>>;
  /** Si el pedido se entregó en la misma dirección de la recogida. */
  entregaEnLaRecogida: boolean;
}

/**
 * Una ventana que el servidor ya no acepta, con el mensaje que dio. vez cuenta los rechazos del pedido: con cada uno, el
 * paso de fecha y hora se abre de nuevo y vuelve a pedir las ventanas.
 */
export interface VentanaRechazada {
  ventana: Ventana;
  mensaje: string;
  vez: number;
}

/** Una dirección que el servidor rechazó para el pedido, por su id_publico, con su motivo. */
export interface DireccionRechazada {
  id: string;
  rechazo: Rechazo;
}

/** Para qué se agrega una dirección en el paso de la dirección: la recogida o la entrega. */
export type ParaQueEsLaDireccion = 'recogida' | 'entrega';

/** Una dirección que la persona agregó en este pedido, con el lugar para el que la agregó. */
export interface DireccionAgregada {
  direccion: Direccion;
  para: ParaQueEsLaDireccion;
}

let actual: PedidoEnCurso | null = null;
const avisos = new Set<() => void>();
// La semilla de las claves de envío de este pedido: otra con cada pedido que empieza, para que el mismo resumen de otro
// pedido no repita la clave.
let semilla = claveDeEnvioNueva();

function poner(siguiente: PedidoEnCurso | null): void {
  actual = siguiente;
  avisos.forEach((avisar) => avisar());
}

/** El pedido en curso, o null si no hay. */
export function leerPedidoEnCurso(): PedidoEnCurso | null {
  return actual;
}

/**
 * Empieza un pedido en esa lavandería, desde su perfil ("Pedir aquí"), sin tipo, kilos ni ventana elegidos. Si había
 * otro, lo reemplaza.
 */
export function empezarPedido({ id_publico, nombre, servicios, kilos, monto_minimo }: LavanderiaDelPedido): void {
  semilla = claveDeEnvioNueva();
  poner({
    lavanderia: { id_publico, nombre, servicios, kilos: kilos ?? null, monto_minimo: monto_minimo ?? null },
    servicio: null,
    kilos: null,
    prendas: [],
    ventana: null,
  });
}

/**
 * Empieza un pedido que repite otro de "Mis pedidos" (historial-E05), con la lavandería y sus precios de hoy y lo que se
 * copió del original: el servicio, si la lavandería todavía lo ofrece; las prendas que siguen en el catálogo, del grupo
 * del servicio, con sus piezas; los kilos de otras prendas, ajustados a los límites de hoy; y la recogida y la entrega
 * que siguen sirviendo, que el paso de la dirección muestra elegidas y vuelve a mandar al servidor. Sin ventana: la
 * persona elige una nueva. Lo que no se copió queda en repeticion, para avisarlo (historial-E19 y E20). Si había otro
 * pedido en curso, lo reemplaza.
 */
export function repetirPedido(lavanderiaDeHoy: LavanderiaDelPedido, copia: RepeticionDelPedido, folio: string | null): void {
  // Es otro pedido: otra semilla, para que el mismo resumen del pedido que se repite no lleve su clave de envío
  // (confirmacion-E21).
  semilla = claveDeEnvioNueva();
  const { id_publico, nombre, servicios, kilos, monto_minimo } = lavanderiaDeHoy;
  const lavanderia = { id_publico, nombre, servicios, kilos: kilos ?? null, monto_minimo: monto_minimo ?? null };
  const ofrecido = copia.servicio.se_ofrece
    ? servicios.find(({ codigo }) => codigo === copia.servicio.codigo)
    : undefined;
  const limites = limitesDeKilos(lavanderia);
  // Los kilos de otras prendas solo van con un servicio por kilo; sin servicio, se quedan para cuando se elija.
  const deOtras = copia.kilos && copia.kilos > 0 ? ajustarKilos(copia.kilos, limites) : 0;
  const kilosDelPedido = ofrecido ? (ofrecido.unidad.codigo === 'kg' ? deOtras : 0) : deOtras || null;
  const prendas = ofrecido
    ? copia.prendas.filter(({ prenda }) => prenda.grupo === GRUPO_POR_SERVICIO[ofrecido.codigo])
    : copia.prendas;
  const yaNoSirven = Object.fromEntries(
    Object.entries(copia.direcciones_que_ya_no_sirven).filter(([, motivo]) => motivo !== null),
  ) as Repeticion['direccionesQueYaNoSirven'];
  poner({
    lavanderia,
    servicio: ofrecido?.codigo ?? null,
    kilos: kilosDelPedido,
    prendas,
    ventana: null,
    recogida: copia.recogida ?? undefined,
    entrega: copia.entrega ?? undefined,
    repeticion: {
      folio,
      prendasQueYaNoEstan: copia.prendas_que_ya_no_estan,
      servicioQueYaNoSeOfrece: ofrecido ? null : copia.servicio.nombre,
      direccionesQueYaNoSirven: yaNoSirven,
      entregaEnLaRecogida: copia.entrega_en_la_recogida,
    },
  });
}

/** Los límites de los kilos del pedido: los que dio el servidor en el perfil, o los de omisión (src/pedido/kilos.ts). */
export function limitesDeKilos(lavanderia: LavanderiaDelPedido): LimitesDeKilos {
  return lavanderia.kilos ?? KILOS_POR_OMISION;
}

/**
 * Guarda el tipo de servicio elegido (perfil-lavanderia-E12), solo uno de los que ofrece la lavandería, con lo que la
 * persona dice que lleva (confirmacion-E16): sus prendas de la libreta, solo las del grupo del servicio, y los kilos de
 * otras prendas, 0 o dentro de los límites y en su paso. Sin kilos, se quedan los que ya tenía, o el mínimo; sin
 * prendas, las que ya tenía del mismo grupo.
 */
export function elegirServicio(codigo: CodigoDeServicio, kilos?: number, prendas?: PrendaElegida[]): void {
  if (!actual || !actual.lavanderia.servicios.some((servicio) => servicio.codigo === codigo)) {
    return;
  }
  const limites = limitesDeKilos(actual.lavanderia);
  const pedidos = kilos ?? actual.kilos ?? limites.minimo;
  const delGrupo = (prendas ?? actual.prendas).filter(
    ({ prenda, piezas }) => prenda.grupo === GRUPO_POR_SERVICIO[codigo] && piezas > 0,
  );
  poner({
    ...actual,
    servicio: codigo,
    kilos: pedidos > 0 ? ajustarKilos(pedidos, limites) : 0,
    prendas: delGrupo,
    creado: undefined,
  });
}

/** Guarda la ventana de recolección elegida, con su fecha, sin cambiar nada de lo que dio el servidor (agenda-E08). */
export function elegirVentana({ inicio, fin, fecha, hora_inicio, hora_fin }: Ventana): void {
  if (!actual) {
    return;
  }
  poner({ ...actual, ventana: { inicio, fin, fecha, hora_inicio, hora_fin }, creado: undefined });
}

/** Agrega al pedido una dirección que la persona acaba de guardar, para la recogida o para la entrega. */
export function agregarDireccion(direccion: Direccion, para: ParaQueEsLaDireccion): void {
  if (!actual) {
    return;
  }
  poner({ ...actual, agregadas: [...(actual.agregadas ?? []), { direccion, para }] });
}

/**
 * Guarda la recogida y la entrega que aceptó el servidor; con la entrega en la misma dirección, las dos son la misma.
 * Los rechazos del resumen se van: el servidor acaba de aceptarlas.
 */
export function elegirDirecciones({ recogida, entrega }: { recogida: Direccion; entrega: Direccion }): void {
  if (!actual) {
    return;
  }
  poner({ ...actual, recogida, entrega, creado: undefined, direccionesRechazadas: undefined });
}

/**
 * Lo que manda el resumen al servidor, del pedido en curso (confirmacion-E05): solo lo que pide CrearPedidoRequest. Los
 * kilos de otras prendas solo cuentan en un servicio que se cobra por kilo (C-298); con la entrega en la recogida, la
 * entrega va vacía. null si al pedido le falta algo para el resumen.
 */
export function solicitudDelPedido(pedido: PedidoEnCurso): SolicitudDePedido | null {
  const servicio = pedido.lavanderia.servicios.find(({ codigo }) => codigo === pedido.servicio);
  const { ventana, recogida, entrega } = pedido;
  if (!servicio || !ventana || !recogida || !entrega) {
    return null;
  }
  const kilos = servicio.unidad.codigo === 'kg' ? (pedido.kilos ?? 0) : 0;
  return {
    lavanderia: pedido.lavanderia.id_publico,
    servicio: servicio.codigo,
    prendas: pedido.prendas.map(({ prenda, piezas }) => ({ prenda: prenda.id_publico, piezas })),
    kilos: kilos > 0 ? kilos : null,
    ventana: { inicio: ventana.inicio, fin: ventana.fin },
    recogida: recogida.id_publico,
    entrega: entrega.id_publico === recogida.id_publico ? null : entrega.id_publico,
  };
}

/**
 * La clave de envío de esa solicitud en este pedido (confirmacion-E21): la misma mientras el resumen no cambie, otra si
 * cambia algo de lo que se manda o si empieza otro pedido.
 */
export function claveDelEnvio(solicitud: SolicitudDePedido): string {
  return `${semilla}-${huellaDelTexto(JSON.stringify(solicitud))}`;
}

/** La clave de envío del resumen del pedido en curso, o null si no hay pedido o le falta algo. */
function claveDelPedidoEnCurso(): string | null {
  const solicitud = actual ? solicitudDelPedido(actual) : null;
  return solicitud ? claveDelEnvio(solicitud) : null;
}

/** Si el pedido en curso sigue siendo el que se mandó con esa clave: nadie cambió el resumen ni empezó otro pedido. */
export function sigueSiendoElEnviado(clave: string): boolean {
  return claveDelPedidoEnCurso() === clave;
}

/**
 * Guarda el id_publico del pedido que el servidor creó al aceptar el resumen (confirmacion-E05 y E07), solo si el pedido
 * en curso sigue siendo el que se mandó con esa clave: una respuesta tardía no se escribe sobre un resumen que ya
 * cambió (hallazgo I2). Dice si lo guardó.
 */
export function guardarPedidoCreado(idPublico: string, clave: string): boolean {
  if (!actual || !sigueSiendoElEnviado(clave)) {
    return false;
  }
  poner({ ...actual, creado: idPublico });
  return true;
}

/**
 * La ventana del pedido ya no se ofrece (confirmacion-E08): queda marcada con el motivo del servidor y el paso de fecha
 * y hora pide otra. Lo demás del pedido queda como estaba.
 */
export function rechazarVentana(mensaje: string): void {
  if (!actual?.ventana) {
    return;
  }
  const vez = (actual.ventanaRechazada?.vez ?? 0) + 1;
  poner({ ...actual, creado: undefined, ventanaRechazada: { ventana: actual.ventana, mensaje, vez } });
}

/**
 * La recogida, la entrega o las dos ya no sirven para el pedido (confirmacion-E08 y E15): quedan marcadas con su motivo
 * y el paso de la dirección lo dice bajo cada una. Siguen elegidas, para que la persona vea cuál fue.
 */
export function rechazarDirecciones(rechazos: Partial<Record<ParaQueEsLaDireccion, Rechazo>>): void {
  if (!actual) {
    return;
  }
  const rechazadas: Partial<Record<ParaQueEsLaDireccion, DireccionRechazada>> = {};
  for (const para of ['recogida', 'entrega'] as const) {
    const direccion = actual[para];
    const rechazo = rechazos[para];
    if (direccion && rechazo) {
      rechazadas[para] = { id: direccion.id_publico, rechazo };
    }
  }
  poner({ ...actual, creado: undefined, direccionesRechazadas: rechazadas });
}

/** Deja la app sin pedido en curso. */
export function vaciarPedidoEnCurso(): void {
  poner(null);
}

function suscribir(avisar: () => void): () => void {
  avisos.add(avisar);
  return () => {
    avisos.delete(avisar);
  };
}

/** El pedido en curso para una pantalla, que se vuelve a pintar cuando cambia. */
export function usePedidoEnCurso(): PedidoEnCurso | null {
  return useSyncExternalStore(suscribir, leerPedidoEnCurso, leerPedidoEnCurso);
}
