// El encuadre del mapa de la pantalla principal (cercanas-E27; P11 de la auditoría del 2026-12-15, E12 de la prueba como
// cliente nuevo): el mapa abre mostrando a la persona y sus lavanderías más cercanas, no solo unas cuadras alrededor de
// ella. Cuántas lavanderías entran al encuadre es configuración (EXPO_PUBLIC_MAPA_LAVANDERIAS_A_ENCUADRAR); las demás
// siguen en el mapa, fuera de la vista inicial. Es grado D: openspec/changes/lavanderias-cercanas/design.md, decisión del
// 2026-12-15.
import type { LavanderiaCercana, Punto } from './api';

// Las que entran al encuadre si la configuración no dice otra cosa: las cinco más cercanas. Es un valor técnico, de
// cuántos pines caben a la vista en un teléfono; no es un dato del negocio.
const LAVANDERIAS_A_ENCUADRAR_POR_OMISION = 5;

/**
 * Cuántas lavanderías cercanas entran al encuadre del mapa. Es opcional: sin la variable, 5. Si trae algo que no es un
 * número entero mayor que cero, falla en vez de inventar otro valor, como el plazo de la API.
 */
export function lavanderiasAEncuadrar(): number {
  // Expo solo incrusta la variable con el acceso directo (src/configuracion/entorno.ts).
  const valor = process.env.EXPO_PUBLIC_MAPA_LAVANDERIAS_A_ENCUADRAR?.trim();
  if (!valor) {
    return LAVANDERIAS_A_ENCUADRAR_POR_OMISION;
  }
  const cuantas = /^\d+$/.test(valor) ? Number(valor) : NaN;
  if (!Number.isSafeInteger(cuantas) || cuantas <= 0) {
    throw new Error('La variable de entorno EXPO_PUBLIC_MAPA_LAVANDERIAS_A_ENCUADRAR no es un número entero mayor que 0.');
  }
  return cuantas;
}

/** Lo que encuadra el mapa: el punto de la persona y sus `cuantas` lavanderías más cercanas, por su distancia. */
export interface EncuadreDeLasCercanas {
  puntos: Punto[];
  /** Cambia solo si cambian las lavanderías que entran: el mapa vuelve a encuadrar cuando cambia. */
  firma: string;
}

export function encuadreDeLasCercanas(
  centro: Punto,
  lavanderias: readonly LavanderiaCercana[],
  cuantas: number,
): EncuadreDeLasCercanas {
  const cercanas = [...lavanderias].sort((una, otra) => una.distancia_metros - otra.distancia_metros).slice(0, cuantas);
  return {
    puntos: [centro, ...cercanas.map(({ latitud, longitud }) => ({ latitud, longitud }))],
    firma: [`${centro.latitud},${centro.longitud}`, ...cercanas.map((lavanderia) => lavanderia.id_publico)].join('|'),
  };
}
