// Las prendas que la persona dice que lleva y el precio estimado de su pedido (C-298 y C-299, que revisan C-296;
// confirmacion-E16 y E19). El catálogo es la libreta de EL CLIENTE (GET /api/catalogos/prendas): cada prenda es de un
// grupo y se cobra por kilo, con su peso teórico, o por pieza, con su precio de la libreta.
//
// - Las prendas que se ofrecen son las del grupo del servicio: lavandería y planchaduría para el lavado estándar y el
//   lavado con planchado; tintorería para el lavado en seco.
// - Los kilos del servicio son los teóricos de las prendas por kilo más los aproximados de otras prendas, redondeados al
//   centésimo; se cobran con el precio por kilo de la lavandería. Las prendas por pieza se cobran con su precio.
// - El precio estimado es la suma, sin el envío. Lo vuelve a calcular el servidor al crear el pedido, con las mismas
//   reglas (servidor/app/Pedidos/PrendasDelPedido.php): la app nunca manda un monto.
//
// El dinero y los pesos no pasan por números con decimales: los precios cuentan en centavos y los pesos en milésimos de
// kilo, y se redondea como la base, la mitad hacia arriba.
import { pedir, type Resultado } from '../configuracion/api';
import { esObjeto } from '../configuracion/lectura';
import type { CodigoDeServicio } from '../perfil/api';
import { sinAcentos } from '../piezas/sinAcentos';
import { centavosDeTexto, precioEstimadoEnCentavos } from './kilos';

/** El contrato del catálogo: GET <ruta>, con la sesión, que contesta { "<clave>": PrendaDelCatalogo[] }. */
export const CONTRATO_DE_LAS_PRENDAS = {
  ruta: 'catalogos/prendas',
  clave: 'prendas',
} as const;

export type GrupoDePrendas = 'lavanderia' | 'tintoreria';
export type FormaDeCobro = 'kilo' | 'pieza';

export interface PrendaDelCatalogo {
  id_publico: string;
  grupo: GrupoDePrendas;
  nombre: string;
  /** Vacía si la libreta no le pone variante. */
  variante: string;
  forma_cobro: FormaDeCobro;
  /** El peso teórico de una pieza, en texto con tres decimales ("0.325"), en las que se cobran por kilo. */
  peso_kg: string | null;
  /** El precio de una pieza, en texto con dos decimales ("95.00"), en las que se cobran por pieza. */
  precio_pieza: string | null;
}

/** Una prenda que la persona agregó y cuántas piezas. */
export interface PrendaElegida {
  prenda: PrendaDelCatalogo;
  piezas: number;
}

/** El grupo de prendas de cada tipo de servicio (C-299). */
export const GRUPO_POR_SERVICIO: Record<CodigoDeServicio, GrupoDePrendas> = {
  estandar: 'lavanderia',
  planchado: 'lavanderia',
  seco: 'tintoreria',
};

/** Cuántas piezas de una prenda, a lo más: el mismo límite técnico del servidor (config/pedidos.php). */
export const PIEZAS_MAXIMAS = 99;

/** GET del catálogo de prendas, con la sesión. Nunca lanza. */
export async function consultarPrendas(token: string): Promise<Resultado<PrendaDelCatalogo[]>> {
  const { ruta, clave } = CONTRATO_DE_LAS_PRENDAS;
  const resultado = await pedir<unknown>(ruta, { metodo: 'GET', token });
  if (!resultado.ok) {
    return resultado;
  }
  const filas = esObjeto(resultado.datos) ? resultado.datos[clave] : null;
  if (!Array.isArray(filas)) {
    return { ok: false, motivo: 'servidor' };
  }
  // Una prenda fuera del contrato no se ofrece; las demás, sí.
  return { ok: true, datos: filas.map(leerPrenda).filter((prenda): prenda is PrendaDelCatalogo => prenda !== null) };
}

/** Una prenda del catálogo leída campo por campo; null si no es del contrato. */
export function leerPrenda(fila: unknown): PrendaDelCatalogo | null {
  if (
    !esObjeto(fila) ||
    typeof fila.id_publico !== 'string' ||
    (fila.grupo !== 'lavanderia' && fila.grupo !== 'tintoreria') ||
    typeof fila.nombre !== 'string' ||
    typeof fila.variante !== 'string' ||
    (fila.forma_cobro !== 'kilo' && fila.forma_cobro !== 'pieza')
  ) {
    return null;
  }
  const peso = typeof fila.peso_kg === 'string' && /^\d+(\.\d{1,3})?$/.test(fila.peso_kg) ? fila.peso_kg : null;
  const precio = typeof fila.precio_pieza === 'string' && centavosDeTexto(fila.precio_pieza) !== null ? fila.precio_pieza : null;
  if ((fila.forma_cobro === 'kilo' && peso === null) || (fila.forma_cobro === 'pieza' && precio === null)) {
    return null;
  }
  return {
    id_publico: fila.id_publico,
    grupo: fila.grupo,
    nombre: fila.nombre,
    variante: fila.variante,
    forma_cobro: fila.forma_cobro,
    peso_kg: fila.forma_cobro === 'kilo' ? peso : null,
    precio_pieza: fila.forma_cobro === 'pieza' ? precio : null,
  };
}

/** Las prendas del catálogo que se ofrecen con ese servicio, en el orden de la libreta. */
export function prendasDelServicio(catalogo: PrendaDelCatalogo[], servicio: CodigoDeServicio | null): PrendaDelCatalogo[] {
  return servicio ? catalogo.filter(({ grupo }) => grupo === GRUPO_POR_SERVICIO[servicio]) : [];
}

/** Una categoría de la libreta, que es el nombre de sus prendas ("Pantalones"), con sus prendas. */
export interface CategoriaDePrendas {
  categoria: string;
  prendas: PrendaDelCatalogo[];
}

/** Las prendas por su categoría de la libreta, cada categoría donde aparece primero y sus prendas en su orden. */
export function porCategoria(prendas: PrendaDelCatalogo[]): CategoriaDePrendas[] {
  const categorias = new Map<string, PrendaDelCatalogo[]>();
  for (const prenda of prendas) {
    categorias.set(prenda.nombre, [...(categorias.get(prenda.nombre) ?? []), prenda]);
  }
  return [...categorias].map(([categoria, deLaCategoria]) => ({ categoria, prendas: deLaCategoria }));
}

/**
 * Las prendas cuyo nombre o variante llevan cada palabra de lo buscado, sin distinguir mayúsculas ni acentos: "sueter"
 * encuentra Suéteres, y "pantalon mezclilla", Pantalones · Mezclilla. Sin nada que buscar, todas.
 */
export function buscarPrendas(prendas: PrendaDelCatalogo[], busqueda: string): PrendaDelCatalogo[] {
  const palabras = sinAcentos(busqueda).split(/\s+/).filter(Boolean);
  return prendas.filter(({ nombre, variante }) => {
    const texto = sinAcentos(`${nombre} ${variante}`);
    return palabras.every((palabra) => texto.includes(palabra));
  });
}

/** Cuántas piezas lleva, de todas sus prendas. */
export function piezasQueLleva(prendas: PrendaElegida[]): number {
  return prendas.reduce((suma, { piezas }) => suma + piezas, 0);
}

/** "Pantalones · Mezclilla", o solo el nombre sin variante. */
export function nombreDeLaPrenda({ nombre, variante }: Pick<PrendaDelCatalogo, 'nombre' | 'variante'>): string {
  return variante ? `${nombre} · ${variante}` : nombre;
}

/** El peso en milésimos de kilo ("0.325" son 325). */
function milesimos(peso: string): number {
  const [enteros, decimales = ''] = peso.split('.');
  return Number(enteros) * 1000 + Number(decimales.padEnd(3, '0'));
}

/** Lo que suma un pedido: sus kilos y su precio estimado, por partes y en total. */
export interface Estimado {
  /** Los kilos del servicio, teóricos más los de otras prendas, redondeados al centésimo; 0 sin kilos. */
  kilos: number;
  /** Los centavos de los kilos por el precio por kilo; null si el precio por kilo no es del contrato. */
  porKilo: number | null;
  /** Los centavos de las prendas por pieza. */
  porPieza: number;
  /** La suma, en centavos; null si no se puede calcular. */
  total: number | null;
}

/**
 * Lo que suma lo que lleva la persona, con el precio por kilo del servicio en la lavandería ("18.00"): los kilos
 * teóricos de sus prendas por kilo más los de otras prendas, por el precio por kilo, y sus prendas por pieza por su
 * precio. Redondea como el servidor.
 */
export function estimar(prendas: PrendaElegida[], kilosDeOtrasPrendas: number, precioPorKilo: string): Estimado {
  let teoricos = 0;
  let porPieza = 0;
  for (const { prenda, piezas } of prendas) {
    if (prenda.forma_cobro === 'kilo' && prenda.peso_kg) {
      teoricos += piezas * milesimos(prenda.peso_kg);
    } else if (prenda.precio_pieza) {
      porPieza += piezas * (centavosDeTexto(prenda.precio_pieza) ?? 0);
    }
  }
  // En milésimos, y al centésimo con la mitad hacia arriba: 3175 milésimos son 3.18 kg.
  const totalEnMilesimos = teoricos + Math.round(kilosDeOtrasPrendas * 1000);
  const kilos = Math.round(totalEnMilesimos / 10) / 100;
  const porKilo = kilos > 0 ? precioEstimadoEnCentavos(kilos, precioPorKilo) : 0;
  return { kilos, porKilo, porPieza, total: porKilo === null ? null : porKilo + porPieza };
}
