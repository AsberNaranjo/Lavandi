// Spec: openspec/changes/resumen-y-confirmacion/specs/confirmacion/spec.md, confirmacion-E16 y E19 (tarea 3.6). Las
// cuentas de lo que lleva la persona en la app (src/pedido/prendas.ts y src/pedido/kilos.ts): los kilos teóricos de las
// prendas por kilo más los de otras prendas, al centésimo como la base, por el precio por kilo, y las prendas por pieza
// por su precio (C-298 y C-299). Las prendas y los precios son de prueba.
import { moverKilosDesdeCero } from '../../src/pedido/kilos';
import {
  buscarPrendas,
  estimar,
  piezasQueLleva,
  porCategoria,
  prendasDelServicio,
  type PrendaDelCatalogo,
} from '../../src/pedido/prendas';
import { lineaDeLoQueLlevas } from '../../src/pedido/textos';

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

// Lo que pidió Arthur al probarlo en su teléfono (tarea 3.7): la libreta por categoría, con un buscador, y una línea fija
// junto a "Continuar" con lo que lleva.
describe('confirmacion-E16: la libreta por categoría, el buscador y la línea de lo que lleva', () => {
  const LIBRETA = [
    prenda({ id_publico: 'p1', nombre: 'Pantalones de prueba', variante: 'Mezclilla' }),
    prenda({ id_publico: 's1', nombre: 'Suéteres de prueba', variante: 'Delgado' }),
    prenda({ id_publico: 'p2', nombre: 'Pantalones de prueba', variante: 'Vestir' }),
    prenda({ id_publico: 'c1', nombre: 'Cobertor de prueba', forma_cobro: 'pieza', peso_kg: null, precio_pieza: '95.00' }),
  ];
  const ids = (prendas: PrendaDelCatalogo[]) => prendas.map(({ id_publico }) => id_publico);

  test('confirmacion-E16 — una categoría por nombre, donde aparece primero, con sus prendas en el orden de la libreta', () => {
    expect(porCategoria(LIBRETA).map(({ categoria, prendas }) => [categoria, ids(prendas)])).toEqual([
      ['Pantalones de prueba', ['p1', 'p2']],
      ['Suéteres de prueba', ['s1']],
      ['Cobertor de prueba', ['c1']],
    ]);
    expect(porCategoria([])).toEqual([]);
  });

  test.each([
    ['', ['p1', 's1', 'p2', 'c1']],
    ['   ', ['p1', 's1', 'p2', 'c1']],
    ['SUETER', ['s1']],
    ['suéteres', ['s1']],
    ['mezclilla', ['p1']],
    ['pantalon vestir', ['p2']],
    ['  Pantalones  ', ['p1', 'p2']],
    ['chamarra', []],
  ] as const)('confirmacion-E16 — buscar «%s» por nombre o variante, sin mayúsculas ni acentos, da %j', (busqueda, esperadas) => {
    expect(ids(buscarPrendas(LIBRETA, busqueda))).toEqual(esperadas);
  });

  test('confirmacion-E16 — las piezas que lleva son las de todas sus prendas', () => {
    expect(piezasQueLleva([])).toBe(0);
    expect(piezasQueLleva([{ prenda: LIBRETA[0], piezas: 2 }, { prenda: LIBRETA[3], piezas: 1 }])).toBe(3);
  });

  test.each([
    [false, 0, null, 'Elige un tipo de servicio para continuar.'],
    [true, 0, null, 'Agrega lo que llevas'],
    [true, 0, { kilos: 0, porKilo: 0, porPieza: 0, total: 0 }, 'Agrega lo que llevas'],
    [true, 3, { kilos: 1.55, porKilo: 1705, porPieza: 0, total: 1705 }, '3 prendas · 1.55 kg · $17.05'],
    [true, 1, { kilos: 0.6, porKilo: 2700, porPieza: 0, total: 2700 }, '1 prenda · 0.6 kg · $27.00'],
    [true, 2, { kilos: 0, porKilo: 0, porPieza: 23400, total: 23400 }, '2 prendas · $234.00'],
    [true, 0, { kilos: 1, porKilo: 4500, porPieza: 0, total: 4500 }, '1 kg · $45.00'],
    [true, 3, { kilos: 1.55, porKilo: null, porPieza: 0, total: null }, '3 prendas · 1.55 kg'],
  ] as const)(
    'confirmacion-E16 — con servicio %p, %p piezas y %j, la línea junto a "Continuar" dice «%s»',
    (servicio, piezas, estimado, linea) => {
      expect(lineaDeLoQueLlevas(servicio, piezas, estimado)).toBe(linea);
    },
  );
});
