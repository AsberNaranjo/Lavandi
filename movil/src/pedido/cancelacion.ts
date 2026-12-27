// La regla de cancelación del pedido, para mostrarla en el resumen antes de pagar (confirmacion-E04;
// NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #9, "política de cancelación"). La decidieron C-259 y C-289, que
// cierran DD-016: se puede cancelar hasta 30 minutos antes de que empiece la ventana de recolección elegida, y el pago se
// devuelve por la pasarela al mismo medio con que se pagó; después ya no se puede cancelar. El pago en efectivo en OXXO
// no lo reembolsa la pasarela (pago-E24): lo devuelve soporte, por un medio que todavía falta decidir.
//
// Quien la hace cumplir es el servidor, con el mismo número en servidor/config/pedidos.php (minutos_para_cancelar): la
// app solo la cuenta aquí porque el resumen se arma antes de que exista el pedido. Ya creado el pedido, la hora límite
// la da el servidor (cancelacion.hora_limite en GET /api/pedidos/{id_publico}) y la app no la vuelve a calcular. Si la
// regla cambia allá, cambia aquí.

/** Hasta cuántos minutos antes del inicio de la ventana de recolección se puede cancelar (C-259 y C-289). */
export const MINUTOS_PARA_CANCELAR = 30;

const MINUTOS_DEL_DIA = 24 * 60;

/**
 * "10:30": la hora de la plaza hasta la que se puede cancelar, de la hora de inicio de la ventana tal como la da la
 * agenda ("11:00"), sin pasarla a la hora del teléfono. Una ventana que empieza poco después de medianoche da la hora
 * del día anterior.
 */
export function horaLimiteDeCancelacion(horaInicio: string): string {
  const [horas, minutos] = horaInicio.split(':').map(Number);
  const limite = (((horas * 60 + minutos - MINUTOS_PARA_CANCELAR) % MINUTOS_DEL_DIA) + MINUTOS_DEL_DIA) % MINUTOS_DEL_DIA;
  return `${String(Math.floor(limite / 60)).padStart(2, '0')}:${String(limite % 60).padStart(2, '0')}`;
}

/**
 * La política en palabras llanas, con la hora límite de la ventana elegida: lo que el resumen muestra antes de "Confirmar
 * y pagar".
 */
export function politicaDeCancelacion(horaLimite: string): string {
  return (
    `Puedes cancelar tu pedido hasta las ${horaLimite}, ${MINUTOS_PARA_CANCELAR} minutos antes de que empiece tu horario ` +
    'de recolección, y te devolvemos tu pago: con tarjeta, a esa misma tarjeta; en efectivo en OXXO, por medio de ' +
    'soporte. Después de esa hora ya no se puede cancelar.'
  );
}
