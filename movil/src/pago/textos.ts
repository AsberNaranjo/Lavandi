// Los textos del pago del pedido (openspec/changes/pago, pago-E02), juntos para revisarlos en un solo lugar. El
// encabezado es el del mock A10. Ninguno nombra a la pasarela: cuando se cambió de Conekta a Stripe (ADR-0024), los
// textos solo sumaron OXXO, que la persona elige en la página de pago.
import { MENSAJES } from '../acceso/mensajes';
import type { FallaDelCheckout } from './api';

export const TEXTOS_DEL_PAGO = {
  encabezado: 'Pago',
  titulo: 'Paga tu pedido',
  // Cuánto se paga: el precio estimado del pedido, el monto de su cobro (pago-E32; C-296).
  totalAPagar: 'Total a pagar',
  // Dónde se paga: en la página de la pasarela, dentro de la app (adenda del 2026-11-22 de ADR-0010, que sigue en
  // ADR-0024). Ahí la persona elige tarjeta u OXXO (NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #10).
  dondeSePaga:
    'Pagas con tarjeta de crédito o débito, o en efectivo en una tienda OXXO, en la página segura de pago, que se abre aquí mismo, sin salir de la app.',
  sinDatosDeTarjeta: 'La app nunca ve ni guarda los datos de tu tarjeta.',
  pagar: 'Pagar',
  // El pedido no existe o es de otra cuenta: el servidor responde igual.
  noEncontrado: 'No encontramos este pedido.',
  // La sesión ya no sirve (401) o la app no la tiene: hay que volver a entrar (pago-E30).
  sinSesion: 'Tu sesión terminó. Vuelve a iniciar sesión para pagar.',
  // El último intento se rechazó (pago-E04 y pago-E08), con el texto del mock A10, sin "o usa otra tarjeta": la
  // persona elige la tarjeta en la página de pago.
  rechazado: 'El pago no se completó. Intenta de nuevo.',
} as const;

// La espera del cobro después del checkout (pago-E08), con el texto del mock A10, sin nombrar a la pasarela.
export const TEXTOS_DE_LA_ESPERA = {
  procesando: 'Procesando pago',
  esperamos: 'Esperamos la confirmación de tu pago.',
  // A los 3 minutos sin confirmación (decisión 32): deja de esperar y ofrece volver a consultar. Ya no habla de OXXO: la
  // ficha que espera el pago tiene su propio aviso (pago-E33).
  enRevision: 'Tu pago sigue en revisión',
  todaviaNo: 'Todavía no recibimos la confirmación de tu pago. Puedes volver a consultar en un momento.',
  volverAConsultar: 'Volver a consultar',
  // La persona volvió del checkout sin pagar: cerró la página de pago o venció (pago-E33). "Intentar de nuevo" lleva a
  // la pantalla de pago del mismo pedido, con su monto.
  sinCompletar: 'No se completó el pago',
  sinCompletarTexto: 'Cerraste la página de pago antes de terminar. Tu pedido sigue esperando su pago.',
  intentarDeNuevo: 'Intentar de nuevo',
  // Con OXXO, el pago llega cuando la persona paga su ficha en la tienda (pago-E12 y pago-E33); cuándo vence la ficha lo
  // fijan DD-012 y DD-056 (pago-E20), así que el texto no da un plazo.
  fichaLista: 'Tu ficha de OXXO está lista',
  fichaListaTexto:
    'Paga tu ficha en cualquier tienda OXXO. Tu pedido se confirma cuando recibamos tu pago; mientras tanto queda por pagar en Mis pedidos.',
  verMiFicha: 'Ver mi ficha',
  verMisPedidos: 'Ver mis pedidos',
  // El cobro no existe o es de otra cuenta: el servidor responde igual.
  noEncontrado: 'No encontramos este pago.',
  // vencido o cancelado: hoy no los pone nada (DD-056, DD-012 y DD-016).
  yaNoSePuedePagar: 'Este cobro ya no se puede pagar.',
} as const;

/**
 * El mensaje de un checkout que no se dio, nunca vacío (pago-E30): el del servidor cuando dice por qué no puede darlo
 * (409, 503) o qué campo rechazó (422); la sesión que terminó (401); sin conexión, con demasiados intentos o con el
 * servidor caído (5xx), sin escenario propio, los mensajes generales de la app, como el resumen.
 */
export function mensajeDelCheckout(falla: FallaDelCheckout): string {
  switch (falla.motivo) {
    case 'no-encontrado':
      return TEXTOS_DEL_PAGO.noEncontrado;
    case 'no-se-puede':
      return falla.mensaje || MENSAJES.servidor;
    case 'invalido':
      return Object.values(falla.errores).flat()[0] || falla.mensaje || MENSAJES.servidor;
    case 'sin-sesion':
      return TEXTOS_DEL_PAGO.sinSesion;
    case 'demasiados-intentos':
      return MENSAJES.demasiadosIntentos;
    case 'sin-conexion':
      return MENSAJES.sinConexion;
    default:
      return MENSAJES.servidor;
  }
}
