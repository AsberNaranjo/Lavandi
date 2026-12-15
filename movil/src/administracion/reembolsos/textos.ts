// Los textos de "Reembolsos por atender" en la app de la administración (pago-E27; tarea 6.4), para revisarlos en un
// solo lugar. Son los del panel (servidor/app/Filament/Pages/ReembolsosPorAtender.php), en palabras de quien atiende.
// Ningún texto trae el nombre del producto ni el dominio.
import type { RazonDelReembolso } from "./api";

export const TEXTOS_DE_LOS_REEMBOLSOS = {
  titulo: "Reembolsos por atender",
  instrucciones:
    "El dinero que se le debe a una persona por un pedido cancelado o rechazado, y que la pasarela no devolvió sola.",
  cargando: "Revisando los reembolsos…",
  sinReembolsos: "No hay reembolsos por atender.",
  intentarDeNuevo: "Intentar de nuevo",
  marcarComoResuelto: "Marcar como resuelto",
  comoSeDevolvio: "Cómo se devolvió",
  ayudaDeLaNota:
    "Úsalo cuando el dinero ya se devolvió por otro medio, como una transferencia. No se puede deshacer.",
  guardar: "Guardar",
  cancelar: "Cancelar",
  /** El mismo mensaje del servidor sin nota (ReembolsosController::SIN_NOTA). */
  sinNota: "Escribe cómo se devolvió el dinero.",
  reintentar: "Reintentar en la pasarela",
  resuelto: "El reembolso quedó resuelto.",
  laPasarelaLoHizo: "La pasarela hizo el reembolso.",
  sigueSinResponder: "La pasarela sigue sin responder.",
} as const;

/** Qué falta en cada reembolso, como lo dice el panel. */
export const RAZONES_DE_LOS_REEMBOLSOS: Record<RazonDelReembolso, string> = {
  efectivo: "Pagó en OXXO: devolver por otro medio",
  sin_respuesta: "La pasarela no respondió",
  fallido: "La pasarela lo rechazó",
};

/** "Pedido 7KQ2M9XA · Durango": el folio y la plaza del reembolso. */
export function pedidoYPlaza(folio: string | null, plaza: string): string {
  return [folio ? `Pedido ${folio}` : "Pedido sin folio", plaza].join(" · ");
}

/** "$180.00 · pagó con tarjeta": el monto y con qué se pagó. */
export function montoYMetodo(
  monto: string,
  metodo: "tarjeta" | "efectivo",
): string {
  return `$${monto} · ${metodo === "efectivo" ? "pagó en efectivo en OXXO" : "pagó con tarjeta"}`;
}
