// Los textos de los pasos del pedido nuevo, juntos para revisarlos en un solo lugar. El pedido va en cuatro pasos
// (decisión 16 del acta del 2026-11-20, C-233); el primero es el tipo de servicio (perfil-lavanderia-E11 a E13) y el
// último, el resumen (resumen-y-confirmacion). Después vienen el pago (sus textos, en src/pago/textos.ts) y la
// confirmación.
import { MENSAJES, mensajeGeneral } from '../acceso/mensajes';
import type { FallaAlCrear, Pedido } from './api';
import { kilosDelServidorEnTexto, kilosEnTexto, pesosEnTexto } from './kilos';
import { nombreDeLaPrenda, type Estimado } from './prendas';
import type { PorQueYaNoSirve, PrendaQueYaNoEsta } from './repeticion';

const PASOS_DEL_PEDIDO = 4;

/** El encabezado de cada paso: "Pedido nuevo · 1 de 4", como en el mock A06. */
export function pasoDelPedido(paso: number): string {
  return `Pedido nuevo · ${paso} de ${PASOS_DEL_PEDIDO}`;
}

export const TEXTOS_DEL_PEDIDO = {
  // La selección de servicio, con el título del mock A06.
  tituloDelServicio: '¿Qué servicio necesitas?',
  continuar: 'Continuar',
  // Sin tipo elegido no se continúa (perfil-lavanderia-E13).
  faltaElServicio: 'Elige un tipo de servicio para continuar.',
} as const;

// Los kilos aproximados de otras prendas, las que no están en la libreta, en el paso del servicio (C-296 y C-298;
// confirmacion-E16). La ayuda dice cómo calcularlos con una báscula, sin suponer cuánto pesa cada prenda. Lo que pasa si
// al pesar sale otra cantidad no se dice, porque no está decidido (DD-012).
export const TEXTOS_DE_LOS_KILOS = {
  pregunta: 'Otras prendas (kilos aproximados)',
  kilosQueLlevas: 'Kilos de otras prendas',
  quitar: (paso: string) => `Quitar ${paso}`,
  agregar: (paso: string) => `Agregar ${paso}`,
  limites: (minimo: string, maximo: string) => `Ninguno, o de ${minimo} a ${maximo}.`,
  comoCalcular:
    'Para lo que no está en la lista. Pésate en una báscula con esa ropa en la bolsa y después sin ella: la diferencia son los kilos.',
} as const;

// Las prendas de la libreta que la persona agrega, en el paso del servicio (C-298 y C-299; confirmacion-E16), y el
// desglose del precio estimado, que se repite en el resumen. Cuándo se paga lo dice sin ambigüedad (C-299).
export const TEXTOS_DE_LAS_PRENDAS = {
  queLlevas: '¿Qué llevas?',
  ayuda: 'Agrega tus prendas y cuántas de cada una. Las que tienen peso se cobran por kilo; las demás, por pieza.',
  eligeUnServicio: 'Elige un servicio para ver sus prendas.',
  cargando: 'Cargando las prendas…',
  // El catálogo no llegó: se puede seguir con los kilos de otras prendas.
  noLlegoLaLista: 'No pudimos cargar la lista de prendas. Puedes indicar los kilos aproximados.',
  porKilo: (peso: string) => `${peso} kg cada una · por kilo`,
  porPieza: (precio: string) => `${precio} por pieza`,
  quitar: (prenda: string) => `Quitar una pieza de ${prenda}`,
  agregar: (prenda: string) => `Agregar una pieza de ${prenda}`,
  piezas: (prenda: string) => `Piezas de ${prenda}`,
  // El buscador y las categorías de la libreta, que se abren y se cierran.
  buscar: 'Buscar prenda',
  sinResultados: (busqueda: string) => `No encontramos prendas con «${busqueda}».`,
  elegidasEnLaCategoria: (piezas: number) => (piezas === 1 ? '1 elegida' : `${piezas} elegidas`),
  // La línea fija junto a "Continuar": lo que lleva, o que falta; sin nada, el botón no se activa.
  agregaLoQueLlevas: 'Agrega lo que llevas',
  prendas: (piezas: number) => (piezas === 1 ? '1 prenda' : `${piezas} prendas`),
  // Debajo del monto mínimo, el mismo que valida el servidor (confirmacion-E20), no se continúa.
  pedidoMinimo: (monto: string) => `El pedido mínimo es de ${monto}; agrega más prendas.`,
  // El desglose del precio estimado.
  porLosKilos: (kilos: string, precio: string) => `${kilos} × ${precio} el kilo`,
  porLasPiezas: 'Prendas por pieza',
  precioEstimado: 'Precio estimado',
  // Cuándo se paga (C-299), sin la marca.
  cuandoPagas:
    'Pagas ahora el precio estimado. Después, la lavandería acepta tu pedido y pasamos por tu ropa en el horario que elegiste. No incluye el envío.',
  // Lo que lleva, en el resumen.
  loQueLlevas: 'Lo que llevas',
  otrasPrendas: (kilos: string) => `Otras prendas: ${kilos}`,
  lineaDePrenda: (piezas: number, prenda: string) => `${piezas} × ${prenda}`,
} as const;

// El resumen, con el título del mock A09 y el componente 6 del design system (vault/design-system/componentes.md).
export const TEXTOS_DEL_RESUMEN = {
  titulo: 'Revisa tu pedido',
  servicio: 'Servicio',
  recoleccion: 'Recolección',
  recogida: 'Recogida',
  entrega: 'Entrega',
  // La entrega en la misma dirección de la recogida (direcciones-E09).
  mismaDeLaRecogida: 'La misma de la recogida',
  // Los kilos que la persona calculó, en la confirmación (C-296; confirmacion-E16).
  kilos: 'Kilos estimados',
  // Cuándo se paga (C-299).
  cuandoPagas: 'Cuándo pagas',
  // El precio se presenta como estimado (confirmacion-E02): kilos por precio por kilo del servicio (C-296). La política
  // de cancelación lleva su texto (confirmacion-E04; src/pedido/cancelacion.ts). El envío no lleva renglón: el Módulo A
  // #9 no lo enumera, y si es un cargo aparte lo dicen DD-019 y DD-025 (confirmacion-E03); una línea bajo el precio dice
  // que no lo incluye.
  precioEstimado: 'Precio estimado',
  noIncluyeElEnvio: 'No incluye el envío.',
  politicaDeCancelacion: 'Política de cancelación',
  porConfirmar: 'Por confirmar',
  // Lo que espera una decisión, sin su número: las DD se quedan en el código (M17 de la auditoría del 2026-12-07).
  todaviaNoEstaDefinido: 'Todavía no está definido',
  // El botón lleva al pago (confirmacion-E07). Con C-188 y C-197 se cobra al estimar, antes de recolectar: es la
  // variante "al pedir" del componente 6 (DD-012, parcial).
  confirmarYPagar: 'Confirmar y pagar',
} as const;

// La confirmación, con los textos del mock A11 (confirmacion-E09).
export const TEXTOS_DE_LA_CONFIRMACION = {
  cargando: 'Cargando tu pedido…',
  confirmado: '¡Pedido confirmado!',
  tuFolioEs: 'Tu folio es',
  // Antes de su pago el pedido no tiene folio, y su estado no se nombra (DD-123, ADR-0021).
  tuPedido: 'Tu pedido',
  sinConfirmar: 'Todavía no está confirmado.',
  // Lo que se pagó: el monto del cobro, el precio estimado del pedido (pago-E32; C-296).
  pagaste: 'Pagaste',
  // No existe o es de otra cuenta: el servidor responde igual (confirmacion-E12).
  noEncontrado: 'No encontramos este pedido.',
  volverAlInicio: 'Volver al inicio',
} as const;

/**
 * La línea fija junto a "Continuar" en el paso del servicio, siempre a la vista mientras se eligen las prendas: "3
 * prendas · 1.55 kg · $17.05". Sin tipo de servicio, o sin prendas ni kilos, dice qué falta.
 */
export function lineaDeLoQueLlevas(servicioElegido: boolean, piezas: number, estimado: Estimado | null): string {
  if (!servicioElegido) {
    return TEXTOS_DEL_PEDIDO.faltaElServicio;
  }
  const kilos = estimado?.kilos ?? 0;
  if (piezas === 0 && kilos === 0) {
    return TEXTOS_DE_LAS_PRENDAS.agregaLoQueLlevas;
  }
  return [
    piezas > 0 ? TEXTOS_DE_LAS_PRENDAS.prendas(piezas) : null,
    kilos > 0 ? kilosEnTexto(kilos) : null,
    estimado?.total ? pesosEnTexto(estimado.total) : null,
  ]
    .filter((parte) => parte !== null)
    .join(' · ');
}

/**
 * Debajo del monto del pedido, en la pantalla de pago y en la confirmación (pago-E32): de dónde sale, los kilos que
 * calculó la persona y su servicio, y que no incluye el envío (C-296; DD-019, DD-025). "Precio estimado por 5.5 kg de
 * Lavado estándar. No incluye el envío."
 */
export function notaDelPrecioEstimado({ servicios, prendas }: Pick<Pedido, 'servicios' | 'prendas'>): string {
  const [servicio] = servicios;
  const kilos = servicio ? kilosDelServidorEnTexto(servicio.cantidad_estimada) : null;
  // Con prendas de la libreta, el precio sale de ellas y de sus kilos: se dice en general (C-298 y C-299).
  const deQue = prendas > 0 ? ' de lo que llevas' : servicio && kilos ? ` por ${kilos} de ${servicio.nombre}` : ' de tu pedido';
  return `Precio estimado${deQue}. ${TEXTOS_DEL_RESUMEN.noIncluyeElEnvio}`;
}

/**
 * El mensaje de un resumen que no se pudo aceptar y que no regresa a otro paso: el del servidor cuando dice por qué no
 * puede crear el pedido (404, 503) o rechaza un campo que este paso no muestra, como el servicio; sin conexión o con el
 * servidor caído, sin escenario propio, los mensajes generales de la app.
 */
export function mensajeAlCrear(falla: FallaAlCrear): string | undefined {
  switch (falla.motivo) {
    case 'no-se-puede':
    case 'ventana':
      return falla.mensaje;
    case 'invalido':
      return mensajeGeneral(falla);
    case 'sin-conexion':
      return MENSAJES.sinConexion;
    default:
      return MENSAJES.servidor;
  }
}

// Repetir un pedido de "Mis pedidos" (historial-E05 e historial-E19 a E23): la pantalla que lo arma y los avisos de lo que
// ya no se pudo copiar, en el paso donde se elige otra vez. El precio no se repite: es el de hoy (historial-E22).
export const TEXTOS_DE_LA_REPETICION = {
  encabezado: 'Repetir pedido',
  armando: 'Armando tu pedido…',
  // La lavandería ya no recibe pedidos (historial-E21): se ofrece elegir otra, en la pantalla principal.
  elegirOtraLavanderia: 'Elegir otra lavandería',
  // En el paso de la dirección, si la de antes ya no sirve (historial-E20).
  buscarOtraLavanderia: 'Buscar otra lavandería',
  // El pedido no existe o es de otra cuenta: el servidor responde igual (historial-E23).
  noEncontrado: 'No encontramos este pedido.',
} as const;

/** "Repetimos tu pedido 3HT8W2QZ…": lo primero que dice el paso del servicio de un pedido que se repite. */
export function repetimosTuPedido(folio: string | null): string {
  const cual = folio ? `tu pedido ${folio}` : 'tu pedido';
  return `Repetimos ${cual}. Revisa lo que llevas y elige una fecha y una hora nuevas; el precio es el de hoy.`;
}

/** La lavandería del pedido ya no recibe pedidos (historial-E21). */
export function yaNoRecibePedidos(lavanderia: string): string {
  return `${lavanderia} ya no recibe pedidos. Elige otra lavandería para tu pedido.`;
}

/** La lavandería ya no ofrece el servicio del pedido (historial-E19). */
export function servicioQueYaNoSeOfrece(lavanderia: string, servicio: string): string {
  return `${lavanderia} ya no ofrece ${servicio}. Elige otro servicio.`;
}

/** Las prendas que salieron de la lista y no se copiaron (historial-E19), cada una con sus piezas. */
export function prendasQueYaNoEstan(prendas: PrendaQueYaNoEsta[]): string {
  const cuales = prendas.map((prenda) => `${nombreDeLaPrenda(prenda)} (${prenda.piezas})`).join(', ');
  return prendas.length === 1
    ? `Ya no está en la lista de prendas y no la agregamos: ${cuales}.`
    : `Ya no están en la lista de prendas y no las agregamos: ${cuales}.`;
}

const POR_QUE_YA_NO_SIRVE: Record<string, string> = {
  direccion_borrada: 'ya no está entre tus direcciones',
  fuera_de_la_zona_de_servicio: 'ya no está en la zona de servicio de esta lavandería',
  fuera_de_la_plaza_de_la_lavanderia: 'está en una zona que esta lavandería no atiende',
};

/** La recogida o la entrega del pedido que ya no sirve para la lavandería (historial-E20). */
export function direccionQueYaNoSirve(para: 'recogida' | 'entrega', motivo: PorQueYaNoSirve): string {
  const por = POR_QUE_YA_NO_SIRVE[motivo] ?? 'ya no sirve para esta lavandería';
  return `La dirección de ${para} de tu pedido anterior ${por}. Elige otra, o busca otra lavandería.`;
}
