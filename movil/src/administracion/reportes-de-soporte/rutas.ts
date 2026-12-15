// Las rutas de los reportes de Soporte de la administración (ADR-0017): la lista, que abre el inicio del módulo, y la
// ficha de cada reporte por su id_publico (administracion-app-E90 y E91).
import type { Href } from 'expo-router';

import { RUTAS_DE_LAS_SECCIONES } from '../rutas';

export const RUTA_DE_LOS_REPORTES: Href = RUTAS_DE_LAS_SECCIONES.reportes;

/** La ficha de un reporte, por su id_publico. */
export function rutaDeLaFichaDelReporte(idPublico: string): Href {
  return { pathname: '/administracion/reportes-de-soporte/[id]', params: { id: idPublico } };
}
