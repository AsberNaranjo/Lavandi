// Spec: openspec/changes/resumen-y-confirmacion/specs/confirmacion/spec.md, confirmacion-E04 (tarea 3.3). La hora
// límite de la política de cancelación que muestra el resumen: 30 minutos antes de que empiece la ventana elegida, en la
// hora de la plaza tal como la da la agenda (C-259 y C-289; src/pedido/cancelacion.ts). El servidor revisa la misma
// regla con servidor/config/pedidos.php.
import { horaLimiteDeCancelacion, MINUTOS_PARA_CANCELAR } from '../../src/pedido/cancelacion';

describe('confirmacion-E04: la hora límite para cancelar', () => {
  test('confirmacion-E04 — son 30 minutos antes del inicio de la ventana, como el servidor', () => {
    expect(MINUTOS_PARA_CANCELAR).toBe(30);
  });

  test.each([
    ['11:00', '10:30'],
    ['09:00', '08:30'],
    ['12:30', '12:00'],
    ['00:15', '23:45'],
    ['00:00', '23:30'],
  ])('confirmacion-E04 — con la ventana a las %s, se puede cancelar hasta las %s', (inicio, limite) => {
    expect(horaLimiteDeCancelacion(inicio)).toBe(limite);
  });
});
