// Spec: openspec/changes/resumen-y-confirmacion/specs/confirmacion/spec.md, confirmacion-E16 (tarea 3.4). Las cuentas
// de los kilos y del precio estimado en la app (src/pedido/kilos.ts): los kilos no salen de los límites ni del paso, el
// precio estimado es kilos por precio por kilo, en centavos y redondeado como la base, y los límites de omisión son los
// de servidor/config/pedidos.php, provisionales (C-296; DD-012, DD-025).
import { readFileSync } from 'node:fs';
import path from 'node:path';

import {
  ajustarKilos,
  KILOS_POR_OMISION,
  kilosEnTexto,
  leerLimitesDeKilos,
  moverKilos,
  pesosEnTexto,
  precioEstimadoEnCentavos,
} from '../../src/pedido/kilos';

describe('confirmacion-E16: los kilos y el precio estimado', () => {
  test('confirmacion-E16 — los límites de omisión son los del servidor: 1, 50 y 0.5 kilos (servidor/config/pedidos.php)', () => {
    const configuracion = readFileSync(path.resolve(__dirname, '..', '..', '..', 'servidor', 'config', 'pedidos.php'), 'utf8');
    const valor = (variable: string) => configuracion.match(new RegExp(`env\\('${variable}', '([^']+)'\\)`))?.[1];

    expect(KILOS_POR_OMISION).toEqual({
      minimo: Number(valor('PEDIDOS_KILOS_MINIMO')),
      maximo: Number(valor('PEDIDOS_KILOS_MAXIMO')),
      paso: Number(valor('PEDIDOS_KILOS_PASO')),
    });
    expect(KILOS_POR_OMISION).toEqual({ minimo: 1, maximo: 50, paso: 0.5 });
  });

  test.each([
    [{ minimo: '1.00', maximo: '50.00', paso: '0.50' }, { minimo: 1, maximo: 50, paso: 0.5 }],
    [{ minimo: '2.25', maximo: '9.00', paso: '0.25' }, { minimo: 2.25, maximo: 9, paso: 0.25 }],
    [{ minimo: 3, maximo: 12, paso: 1.5 }, { minimo: 3, maximo: 12, paso: 1.5 }],
  ])('confirmacion-E16 — lee los límites que manda el servidor: %j', (crudos, leidos) => {
    expect(leerLimitesDeKilos(crudos)).toEqual(leidos);
  });

  test.each([
    ['nada', undefined],
    ['vacío', null],
    ['sin paso', { minimo: '1.00', maximo: '50.00' }],
    ['paso en cero', { minimo: '1.00', maximo: '50.00', paso: '0.00' }],
    ['negativos', { minimo: '-1.00', maximo: '50.00', paso: '0.50' }],
    ['texto', { minimo: 'uno', maximo: '50.00', paso: '0.50' }],
    ['mínimo arriba del máximo', { minimo: '60.00', maximo: '50.00', paso: '0.50' }],
    ['mínimo fuera del paso', { minimo: '1.25', maximo: '50.00', paso: '0.50' }],
    ['tres decimales', { minimo: '1.00', maximo: '50.00', paso: '0.125' }],
  ])('confirmacion-E16 — unos límites que no sirven (%s) no se usan', (_caso, crudos) => {
    expect(leerLimitesDeKilos(crudos)).toBeNull();
  });

  test.each([
    [0, 1],
    [0.7, 1],
    [1.3, 1.5],
    [2.24, 2],
    [60, 50],
    [5.5, 5.5],
  ])('confirmacion-E16 — %p kilos quedan en %p: dentro de los límites y en el paso', (kilos, ajustados) => {
    expect(ajustarKilos(kilos, KILOS_POR_OMISION)).toBe(ajustados);
  });

  test('confirmacion-E16 — un paso más o menos, sin salir de los límites ni del paso, y sin el ruido de los decimales', () => {
    const limites = { minimo: 0.1, maximo: 1, paso: 0.1 };
    let kilos = 0.1;
    for (let vez = 0; vez < 2; vez += 1) {
      kilos = moverKilos(kilos, 1, limites);
    }
    expect(kilos).toBe(0.3);
    expect(moverKilos(1, 1, limites)).toBe(1);
    expect(moverKilos(0.1, -1, limites)).toBe(0.1);
  });

  test.each([
    [1, '45.00', 4500],
    [5.5, '18.00', 9900],
    [2.5, '18.25', 4563],
    [0.25, '18.10', 453],
    [50, '60.00', 300000],
    [3, '18', 5400],
    [1.1, '0.10', 11],
  ])('confirmacion-E16 — %p kilos a $%s el kilo dan %p centavos, redondeados como la base', (kilos, precio, centavos) => {
    expect(precioEstimadoEnCentavos(kilos, precio)).toBe(centavos);
  });

  test('confirmacion-E16 — con un precio que no es del contrato no hay precio estimado', () => {
    expect(precioEstimadoEnCentavos(2, '18.255')).toBeNull();
    expect(precioEstimadoEnCentavos(2, 'gratis')).toBeNull();
  });

  test.each([
    [9900, '$99.00'],
    [4563, '$45.63'],
    [5, '$0.05'],
    [300000, '$3,000.00'],
    [123456789, '$1,234,567.89'],
  ])('confirmacion-E16 — %p centavos se leen %s', (centavos, texto) => {
    expect(pesosEnTexto(centavos)).toBe(texto);
  });

  test.each([
    [1, '1 kg'],
    [5.5, '5.5 kg'],
    [2.25, '2.25 kg'],
    [0.1 + 0.2, '0.3 kg'],
  ])('confirmacion-E16 — %p kilos se leen %s', (kilos, texto) => {
    expect(kilosEnTexto(kilos)).toBe(texto);
  });
});
