// Los textos de los pasos del pedido nuevo, juntos para revisarlos en un solo lugar. El pedido va en cuatro pasos
// (decisión 16 del acta del 2026-11-20, C-233); el primero es el tipo de servicio (perfil-lavanderia-E11 a E13) y el
// último, el resumen (resumen-y-confirmacion). Después vienen el pago (sus textos, en src/pago/textos.ts) y la
// confirmación.
import { MENSAJES, mensajeGeneral } from '../acceso/mensajes';
import type { FallaAlCrear, Pedido } from './api';
import { kilosDelServidorEnTexto } from './kilos';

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

// Los kilos que la persona calcula que lleva, en el paso del servicio (C-296; confirmacion-E16). La ayuda dice cómo
// calcularlos con una báscula, sin suponer cuánto pesa cada prenda: no hay tabulador de pesos (DD-124). Lo que pasa si
// al pesar sale otra cantidad no se dice, porque no está decidido (DD-012).
export const TEXTOS_DE_LOS_KILOS = {
  pregunta: '¿Cuántos kilos calculas que llevas?',
  kilosQueLlevas: 'Kilos que calculas',
  quitar: (paso: string) => `Quitar ${paso}`,
  agregar: (paso: string) => `Agregar ${paso}`,
  limites: (minimo: string, maximo: string) => `Puedes elegir de ${minimo} a ${maximo}.`,
  precioEstimado: 'Precio estimado',
  // Sin servicio elegido no hay precio por kilo con que estimar.
  eligeUnServicio: 'Elige un servicio',
  comoCalcular:
    'Para calcularlos, pésate en una báscula con tu ropa en la bolsa y después sin ella: la diferencia son los kilos que llevas.',
  // El envío sigue sin precio (DD-019, DD-025): el estimado no lo incluye y no se inventa.
  sinEnvio: 'El precio estimado es por los kilos que indicas y no incluye el envío.',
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
  // Los kilos que la persona calculó, debajo del servicio (C-296; confirmacion-E16).
  kilos: 'Kilos que calculas',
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
  // Lo que se pagó: el monto del cobro, el precio estimado del pedido (pago-E28; C-296).
  pagaste: 'Pagaste',
  // No existe o es de otra cuenta: el servidor responde igual (confirmacion-E12).
  noEncontrado: 'No encontramos este pedido.',
  volverAlInicio: 'Volver al inicio',
} as const;

/**
 * Debajo del monto del pedido, en la pantalla de pago y en la confirmación (pago-E28): de dónde sale, los kilos que
 * calculó la persona y su servicio, y que no incluye el envío (C-296; DD-019, DD-025). "Precio estimado por 5.5 kg de
 * Lavado estándar. No incluye el envío."
 */
export function notaDelPrecioEstimado({ servicios }: Pick<Pedido, 'servicios'>): string {
  const [servicio] = servicios;
  const kilos = servicio ? kilosDelServidorEnTexto(servicio.cantidad_estimada) : null;
  const deQue = servicio && kilos ? ` por ${kilos} de ${servicio.nombre}` : ' de tu pedido';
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
