// Las rutas del Módulo D (ADR-0017; ADR-0022, decisión 11): el inicio del módulo, a donde entra la cuenta de
// administración (administracion-app-E02), y la pantalla de cada sección que el inicio lista (administracion-app-E03;
// design.md, sección 5). Cada sección es una pantalla de la pila de app/administracion/; las fichas de una lavandería, un
// repartidor o un usuario las nombra la sección en sus propias rutas.
import type { Href } from 'expo-router';

export const RUTA_DEL_INICIO_DE_LA_ADMINISTRACION: Href = '/administracion';

/**
 * Los reembolsos que la pasarela no hizo (pago-E27; tarea 6.4 de openspec/changes/pago/tasks.md). No es una sección del
 * mosaico: se llega desde su renglón de "Para atender".
 */
export const RUTA_DE_LOS_REEMBOLSOS: Href = '/administracion/reembolsos';

/** La pantalla de cada sección del inicio, en el orden en que el inicio las lista. */
export const RUTAS_DE_LAS_SECCIONES = {
  lavanderias: '/administracion/lavanderias',
  repartidores: '/administracion/repartidores',
  usuarios: '/administracion/usuarios',
  monitoreo: '/administracion/monitoreo',
  comisiones: '/administracion/comisiones',
  ingresos: '/administracion/ingresos',
  conciliacion: '/administracion/conciliacion',
  avisos: '/administracion/avisos',
  // Los reportes del formulario de Soporte (Módulo A #16; hallazgo M13): le llegan a la administración (DD-108).
  reportes: '/administracion/reportes-de-soporte',
  indicadores: '/administracion/indicadores',
  descargas: '/administracion/descargas',
} as const satisfies Record<string, Href>;

export type Seccion = keyof typeof RUTAS_DE_LAS_SECCIONES;
