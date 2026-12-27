// Los reportes del formulario de Soporte en la administración de la app (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3,
// Módulo A #16, "formulario de reporte"; hallazgo M13 de la auditoría del 2026-12-07; administracion-app-E90 a E92): la
// lista con el filtro por estado, la ficha de cada reporte y "Marcar como atendido". Es la lectura provisional de
// DD-108, que sigue abierta: el reporte le llega a la administración; cómo se le responde a la persona no lo dice
// todavía la DD. Va por el cliente de la administración (src/administracion/api.ts), que pone el token, cierra la sesión
// con un 401 y entrega el 404 como que no existe. Como las demás consultas, nunca lanza: devuelve un Resultado.
//
// El contrato es el del comentario de servidor/app/Http/Controllers/Api/Administracion/ReportesDeSoporteController.php:
//
//     El reporte, igual en la lista y en la ficha:
//     {
//       "id_publico": "01jd8x6m3v2c9q4w5e7r8t0y1z",
//       "descripcion": "La camisa azul llegó con una mancha.",
//       "estado": "recibido" | "atendido",
//       "recibido_en": "2026-12-03T18:30:00Z",        en UTC
//       "atendido_en": "2026-12-04T15:00:00Z" | null, en UTC; null si no se ha atendido
//       "usuario": { "id_publico", "correo", "nombre" | null, "telefono" | null },
//       "pedido": { "id_publico", "folio" | null } | null,
//       "plaza": "Plaza de prueba" | null
//     }
//
//     GET  /api/administracion/reportes-de-soporte?estado=recibido|atendido&pagina=2
//          200 { "reportes": [ … ], "pagina": { actual, ultima, por_pagina, total }, "estado": "recibido" | null }
//     GET  /api/administracion/reportes-de-soporte/{id_publico}             200 { "reporte": { … } }
//     POST /api/administracion/reportes-de-soporte/{id_publico}/atencion    200 { "reporte": { …atendido… } }
//          Guarda la hora de ahora; uno ya atendido se queda con su hora. No le responde nada a la persona.
//     404  { "message": "No existe el reporte." }
//
// Una respuesta fuera del contrato no se pinta a medias: cuenta como falla del servidor.
import { esObjeto } from '../../configuracion/lectura';
import type { PedirALaAdministracion, ResultadoDeLaAdministracion } from '../api';

/** Las rutas y los campos del contrato, en un solo lugar para ajustarlo. */
export const CONTRATO_DE_LOS_REPORTES = {
  ruta: 'reportes-de-soporte',
  estado: 'estado',
  pagina: 'pagina',
  atencion: 'atencion',
} as const;

/** Los dos estados de un reporte: sin atender (recibido) y atendido. */
export const ESTADOS_DEL_REPORTE = ['recibido', 'atendido'] as const;
export type EstadoDelReporte = (typeof ESTADOS_DEL_REPORTE)[number];

/** Un reporte de Soporte, como lo da la API. */
export interface ReporteDeSoporte {
  id_publico: string;
  descripcion: string;
  estado: EstadoDelReporte;
  /** En UTC, ISO 8601. */
  recibido_en: string;
  atendido_en: string | null;
  usuario: { id_publico: string; correo: string; nombre: string | null; telefono: string | null };
  /** El pedido que eligió la persona; null si no eligió ninguno. Su folio es null si no se pagó. */
  pedido: { id_publico: string; folio: string | null } | null;
  plaza: string | null;
}

export interface PaginaDeReportes {
  actual: number;
  ultima: number;
  por_pagina: number;
  total: number;
}

export interface ListaDeReportes {
  reportes: ReporteDeSoporte[];
  pagina: PaginaDeReportes;
  /** El filtro que aplicó el servidor; null sin filtro. */
  estado: EstadoDelReporte | null;
}

/** Lo que pide la lista: el estado, o todos, y la página, de 1 en adelante. */
export interface ConsultaDeReportes {
  estado: EstadoDelReporte | null;
  pagina: number;
}

/** GET de la lista, con el filtro por estado y la página (administracion-app-E90). */
export async function consultarReportes(
  pedir: PedirALaAdministracion,
  { estado, pagina }: ConsultaDeReportes,
): Promise<ResultadoDeLaAdministracion<ListaDeReportes>> {
  const { ruta } = CONTRATO_DE_LOS_REPORTES;
  const parametros: string[] = [];
  if (estado !== null) {
    parametros.push(`${CONTRATO_DE_LOS_REPORTES.estado}=${estado}`);
  }
  if (pagina > 1) {
    parametros.push(`${CONTRATO_DE_LOS_REPORTES.pagina}=${pagina}`);
  }
  const resultado = await pedir<unknown>(parametros.length > 0 ? `${ruta}?${parametros.join('&')}` : ruta);
  if (!resultado.ok) {
    return resultado;
  }
  const lista = leerLista(resultado.datos);
  return lista ? { ok: true, datos: lista } : { ok: false, motivo: 'servidor' };
}

/** GET de la ficha del reporte (administracion-app-E91); 404 si no existe. */
export async function consultarReporte(
  pedir: PedirALaAdministracion,
  idPublico: string,
): Promise<ResultadoDeLaAdministracion<ReporteDeSoporte>> {
  return conElReporte(await pedir<unknown>(rutaDelReporte(idPublico)));
}

/** POST de la atención del reporte (administracion-app-E92): responde su ficha, ya atendida. */
export async function atenderElReporte(
  pedir: PedirALaAdministracion,
  idPublico: string,
): Promise<ResultadoDeLaAdministracion<ReporteDeSoporte>> {
  return conElReporte(
    await pedir<unknown>(`${rutaDelReporte(idPublico)}/${CONTRATO_DE_LOS_REPORTES.atencion}`, { metodo: 'POST' }),
  );
}

function rutaDelReporte(idPublico: string): string {
  return `${CONTRATO_DE_LOS_REPORTES.ruta}/${encodeURIComponent(idPublico)}`;
}

// { "reporte": … } en el reporte leído, o la falla como llegó; fuera del contrato, falla del servidor.
function conElReporte(resultado: ResultadoDeLaAdministracion<unknown>): ResultadoDeLaAdministracion<ReporteDeSoporte> {
  if (!resultado.ok) {
    return resultado;
  }
  const reporte = esObjeto(resultado.datos) ? leerReporte(resultado.datos.reporte) : null;
  return reporte ? { ok: true, datos: reporte } : { ok: false, motivo: 'servidor' };
}

function leerLista(datos: unknown): ListaDeReportes | null {
  if (!esObjeto(datos) || !Array.isArray(datos.reportes)) {
    return null;
  }
  const reportes = datos.reportes.map(leerReporte);
  const pagina = leerPagina(datos.pagina);
  const estado = datos.estado === null ? null : esEstado(datos.estado) ? datos.estado : undefined;
  if (pagina === null || estado === undefined || !reportes.every((reporte) => reporte !== null)) {
    return null;
  }
  return { reportes: reportes as ReporteDeSoporte[], pagina, estado };
}

function leerPagina(datos: unknown): PaginaDeReportes | null {
  if (!esObjeto(datos)) {
    return null;
  }
  const { actual, ultima, por_pagina: porPagina, total } = datos;
  if (![actual, ultima, porPagina, total].every((valor) => Number.isInteger(valor))) {
    return null;
  }
  return { actual: actual as number, ultima: ultima as number, por_pagina: porPagina as number, total: total as number };
}

function leerReporte(datos: unknown): ReporteDeSoporte | null {
  if (
    !esObjeto(datos) ||
    typeof datos.id_publico !== 'string' ||
    typeof datos.descripcion !== 'string' ||
    !esEstado(datos.estado) ||
    typeof datos.recibido_en !== 'string' ||
    !textoOVacio(datos.atendido_en) ||
    !textoOVacio(datos.plaza)
  ) {
    return null;
  }
  const usuario = leerUsuario(datos.usuario);
  const pedido = datos.pedido === null ? null : leerPedido(datos.pedido);
  if (usuario === null || pedido === undefined) {
    return null;
  }
  return {
    id_publico: datos.id_publico,
    descripcion: datos.descripcion,
    estado: datos.estado,
    recibido_en: datos.recibido_en,
    atendido_en: datos.atendido_en,
    usuario,
    pedido,
    plaza: datos.plaza,
  };
}

function leerUsuario(datos: unknown): ReporteDeSoporte['usuario'] | null {
  if (
    !esObjeto(datos) ||
    typeof datos.id_publico !== 'string' ||
    typeof datos.correo !== 'string' ||
    !textoOVacio(datos.nombre) ||
    !textoOVacio(datos.telefono)
  ) {
    return null;
  }
  return { id_publico: datos.id_publico, correo: datos.correo, nombre: datos.nombre, telefono: datos.telefono };
}

/** El pedido del reporte; undefined si no tiene la forma del contrato. */
function leerPedido(datos: unknown): ReporteDeSoporte['pedido'] | undefined {
  if (!esObjeto(datos) || typeof datos.id_publico !== 'string' || !textoOVacio(datos.folio)) {
    return undefined;
  }
  return { id_publico: datos.id_publico, folio: datos.folio };
}

function esEstado(valor: unknown): valor is EstadoDelReporte {
  return ESTADOS_DEL_REPORTE.includes(valor as EstadoDelReporte);
}

/** Un texto o null. */
function textoOVacio(valor: unknown): valor is string | null {
  return valor === null || typeof valor === 'string';
}
