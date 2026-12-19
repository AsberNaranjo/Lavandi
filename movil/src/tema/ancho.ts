// El ancho de la pantalla, para que el Módulo B se lea bien en tableta y en celular (C-314 y C-318; pedidos-lavanderia-E20
// y E21, alta-lavanderias-E38, historial-lavanderia-E09 y agenda-E21). La composición de cada pantalla está en
// openspec/changes/pedidos-de-la-lavanderia/design.md, "La tableta". No sale de tokens.json: es una regla de
// composición, no un valor del design system.
import { useWindowDimensions } from 'react-native';

/**
 * Desde este ancho, en dp, la pantalla es de tableta: el ancho con que Android separa las tabletas (los recursos
 * sw600dp). Un celular grande mide de 360 a 430 dp; una tableta de 7 pulgadas en vertical, unos 600.
 */
export const ANCHO_DE_TABLETA = 600;

/** El ancho máximo, en dp, de una columna de lectura en tableta: los formularios y las listas que se leen de arriba abajo. */
export const ANCHO_DE_LECTURA = 640;

/** Si la ventana mide ANCHO_DE_TABLETA o más. Cambia sola si la ventana cambia de ancho. */
export function usePantallaAncha(): boolean {
  return useWindowDimensions().width >= ANCHO_DE_TABLETA;
}
