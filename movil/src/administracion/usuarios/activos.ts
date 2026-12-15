// El filtro de usuarios activos de la lista de usuarios (administracion-app-E26): los periodos que ofrece la pantalla y
// cómo se leen. La regla de quién cuenta como activo es la del servidor (App\Indicadores\UsuariosActivos, lectura
// provisional de DD-111): aquí solo se arman los dos días que se le piden.
//
// Los periodos terminan hoy, en el día del teléfono, y cuentan hacia atrás: hoy, los últimos 7 días y los últimos 30.
// El servidor responde el periodo que aplicó, y la pantalla dice ese, no el que pidió.
import type { PeriodoDeActividad } from './api';

/** Todos, o los activos de hoy, de los últimos 7 días o de los últimos 30. */
export const FILTROS_DE_ACTIVOS = ['todos', 'hoy', 'semana', 'mes'] as const;
export type FiltroDeActivos = (typeof FILTROS_DE_ACTIVOS)[number];

/** Cuántos días cuenta cada filtro, hoy incluido. */
const DIAS: Record<Exclude<FiltroDeActivos, 'todos'>, number> = { hoy: 1, semana: 7, mes: 30 };

/** El periodo que se le pide al servidor con ese filtro, que termina hoy; null con "todos". */
export function periodoDelFiltro(filtro: FiltroDeActivos, hoy: Date = new Date()): PeriodoDeActividad | null {
  if (filtro === 'todos') {
    return null;
  }
  const desde = new Date(hoy.getFullYear(), hoy.getMonth(), hoy.getDate() - (DIAS[filtro] - 1));
  return { desde: diaDe(desde), hasta: diaDe(hoy) };
}

/** "Activos del 05/11/2026 al 04/12/2026": el periodo que aplicó el servidor. */
export function periodoEnTexto({ desde, hasta }: PeriodoDeActividad): string {
  return desde === hasta ? `Activos el ${diaEnTexto(desde)}` : `Activos del ${diaEnTexto(desde)} al ${diaEnTexto(hasta)}`;
}

/** El día del teléfono como AAAA-MM-DD. */
function diaDe(fecha: Date): string {
  const mes = String(fecha.getMonth() + 1).padStart(2, '0');
  const dia = String(fecha.getDate()).padStart(2, '0');
  return `${fecha.getFullYear()}-${mes}-${dia}`;
}

/** "2026-11-05" como "05/11/2026". */
function diaEnTexto(fecha: string): string {
  const [anio, mes, dia] = fecha.split('-');
  return `${dia}/${mes}/${anio}`;
}
