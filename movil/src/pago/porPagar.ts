// El pago que espera un pedido por pagar, como lo dan "Mis pedidos" y el detalle del pedido (pago-E31;
// servidor/app/Pedidos/PagoPendiente.php): su precio estimado, si todavía se puede pagar y, si no, por qué. Con él, la
// persona vuelve a pagar un pedido cuyo checkout cerró o cuya app se cerró: la lista y el detalle ofrecen "Pagar", que
// abre la misma pantalla de pago (C-296). Un pedido por pagar no se cancela: el servidor no lo permite (estados-E30).
import { esObjeto } from '../configuracion/lectura';
import { montoEnTexto } from '../pedido/kilos';

/** Por qué ya no se puede pagar: no tiene precio estimado, o su ventana de recolección ya empezó. */
export type MotivoSinPago = 'sin_precio_estimado' | 'hora_de_recoleccion_pasada';
const MOTIVOS: readonly MotivoSinPago[] = ['sin_precio_estimado', 'hora_de_recoleccion_pasada'];

export interface PagoPorHacer {
  /** En pesos con dos decimales ("99.00"), o null sin precio estimado. */
  monto: string | null;
  se_puede: boolean;
  motivo: MotivoSinPago | null;
}

/** El pago que espera, leído campo por campo; null si no espera ninguno, o si no es del contrato. */
export function leerPorPagar(valor: unknown): PagoPorHacer | null {
  if (!esObjeto(valor) || typeof valor.se_puede !== 'boolean') {
    return null;
  }
  const monto = typeof valor.monto === 'string' && /^\d+\.\d{2}$/.test(valor.monto) ? valor.monto : null;
  const motivo = MOTIVOS.includes(valor.motivo as MotivoSinPago) ? (valor.motivo as MotivoSinPago) : null;
  return { monto, se_puede: valor.se_puede, motivo };
}

export const TEXTOS_POR_PAGAR = {
  // El título de un pedido sin folio: todavía no se paga.
  pedidoPorPagar: 'Pedido por pagar',
  esperaSuPago: 'Este pedido espera su pago',
  // El pedido no se recolecta hasta que se pague (C-188).
  sinPagoNoSeRecolecta: 'No pasamos por tu ropa hasta que esté pagado.',
  precioEstimado: 'Precio estimado',
  noIncluyeElEnvio: 'No incluye el envío.',
  pagar: 'Pagar',
  // Ya no se puede pagar, con su motivo en palabras llanas.
  horaPasada: 'Su hora de recolección ya pasó. Haz un pedido nuevo.',
  sinPrecioEstimado: 'Este pedido no tiene precio estimado. Hazlo de nuevo para pagarlo.',
} as const;

/** "Pagar $99.00", o "Pagar" sin monto: el botón de un pedido que se puede pagar. */
export function pagarEnTexto(pago: PagoPorHacer): string {
  const monto = montoEnTexto(pago.monto);
  return monto ? `${TEXTOS_POR_PAGAR.pagar} ${monto}` : TEXTOS_POR_PAGAR.pagar;
}

/** Por qué ya no se puede pagar, o null si se puede. */
export function sinPagoEnTexto(pago: PagoPorHacer): string | null {
  if (pago.se_puede) {
    return null;
  }
  return pago.motivo === 'hora_de_recoleccion_pasada' ? TEXTOS_POR_PAGAR.horaPasada : TEXTOS_POR_PAGAR.sinPrecioEstimado;
}
