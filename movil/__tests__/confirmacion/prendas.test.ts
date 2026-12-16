// Spec: openspec/changes/resumen-y-confirmacion/specs/confirmacion/spec.md, confirmacion-E16 y E19 (tarea 3.6). Las
// cuentas de lo que lleva la persona en la app (src/pedido/prendas.ts y src/pedido/kilos.ts): los kilos teóricos de las
// prendas por kilo más los de otras prendas, al centésimo como la base, por el precio por kilo, y las prendas por pieza
// por su precio (C-298 y C-299). Las prendas y los precios son de prueba.
import { moverKilosDesdeCero } from '../../src/pedido/kilos';
import { estimar, prendasDelServicio, type PrendaDelCatalogo } from '../../src/pedido/prendas';

function prenda(datos: Partial<PrendaDelCatalogo>): PrendaDelCatalogo {
  return {
    id_publico: '01jd00000000000000000000r1',
    grupo: 'lavanderia',
    nombre: 'Prenda de prueba',
    variante: '',
    forma_cobro: 'kilo',
    peso_kg: '0.5',
    precio_pieza: null,
    ...datos,
  };
}

const LIMITES = { minimo: 1, maximo: 3, paso: 0.5 };

describe('confirmacion-E16 y E19: lo que suma lo que lleva', () => {
  test.each([
    // [prendas por kilo (piezas, peso), por pieza (piezas, precio), otras, precio por kilo, kilos, por kilo, por pieza, total]
    [[[3, '0.325']], [], 0, '45.00', 0.98, 4410, 0, 4410],
    [[[3, '0.325']], [], 1, '45.00', 1.98, 8910, 0, 8910],
    [[[2, '0.6'], [1, '1']], [[2, '95.00']], 0, '18.00', 2.2, 3960, 19000, 22960],
    [[], [[1, '117.00']], 0, '45.00', 0, 0, 11700, 11700],
    [[], [], 2.5, '18.25', 2.5, 4563, 0, 4563],
    [[[1, '0.005']], [], 0, '10.00', 0.01, 10, 0, 10],
  ] as const)(
    'confirmacion-E19 — %j por kilo y %j por pieza, con %p kg de otras a $%s: %p kg, %p y %p centavos, %p en total',
    (porKilo, porPieza, otras, precio, kilos, centavosPorKilo, centavosPorPieza, total) => {
      const elegidas = [
        ...porKilo.map(([piezas, peso]) => ({ prenda: prenda({ peso_kg: peso }), piezas })),
        ...porPieza.map(([piezas, precioPieza]) => ({
          prenda: prenda({ forma_cobro: 'pieza', peso_kg: null, precio_pieza: precioPieza }),
          piezas,
        })),
      ];

      expect(estimar(elegidas, otras, precio)).toEqual({
        kilos,
        porKilo: centavosPorKilo,
        porPieza: centavosPorPieza,
        total,
      });
    },
  );

  test('confirmacion-E19 — las prendas que se ofrecen son las del grupo del servicio; sin servicio, ninguna', () => {
    const catalogo = [prenda({ id_publico: 'l' }), prenda({ id_publico: 't', grupo: 'tintoreria' })];

    expect(prendasDelServicio(catalogo, 'estandar').map(({ id_publico }) => id_publico)).toEqual(['l']);
    expect(prendasDelServicio(catalogo, 'planchado').map(({ id_publico }) => id_publico)).toEqual(['l']);
    expect(prendasDelServicio(catalogo, 'seco').map(({ id_publico }) => id_publico)).toEqual(['t']);
    expect(prendasDelServicio(catalogo, null)).toEqual([]);
  });

  test.each([
    [0, 1, 1],
    [0, -1, 0],
    [1, -1, 0],
    [1, 1, 1.5],
    [3, 1, 3],
    [2.5, -1, 2],
  ] as const)('confirmacion-E16 — los kilos de otras prendas: de %p, %p paso, quedan en %p', (kilos, direccion, quedan) => {
    expect(moverKilosDesdeCero(kilos, direccion, LIMITES)).toBe(quedan);
  });
});
