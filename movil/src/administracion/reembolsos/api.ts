// Los reembolsos que la pasarela no hizo, para que la administración los atienda en la app (pago-E27; tarea 6.4 de
// openspec/changes/pago/tasks.md): el efectivo de OXXO, que la pasarela no reembolsa (pago-E24; DD-148), los que se
// quedaron sin respuesta de la pasarela y los que la pasarela rechazó. Va por el cliente de la administración
// (src/administracion/api.ts), que pone el token, cierra la sesión con un 401 y entrega el 409 y el 404 con su motivo.
// Como las demás consultas, nunca lanza: devuelve un Resultado.
//
// El contrato es el del comentario de servidor/app/Http/Controllers/Api/Administracion/ReembolsosController.php:
//
//     GET /api/administracion/reembolsos            Los que esperan, del más antiguo al más nuevo
//     200  { "reembolsos": [ { ...el reembolso... } ] }
//
//     POST /api/administracion/reembolsos/{id_publico}/resolucion   { "nota": "…" }   Lo resuelve a mano
//     200  { "reembolso": { ...ya reembolsado, con "resuelto_en" y "nota"... } }
//     422  la nota vacía o de más de 1000 caracteres, con su error en "nota"
//     409  ya no espera: la pasarela lo hizo o alguien más lo resolvió
//
//     POST /api/administracion/reembolsos/{id_publico}/reintento    Se lo vuelve a pedir a la pasarela
//     200  { "reembolso": { ...como quedó... } }
//     409  no se quedó sin respuesta: no se puede reintentar
//
//     404  { "message": "No existe el reembolso." }
//
// El reembolso:
//
//     {
//       "id_publico": "01jd8x6m3v2c9q4w5e7r8t0y1u",
//       "estado": "pendiente" | "reembolsado" | "fallido",
//       "razon": "efectivo" | "sin_respuesta" | "fallido" | null,   por qué espera; null ya atendido
//       "monto": "180.00",
//       "metodo": "tarjeta" | "efectivo",
//       "motivo": "La lavandería rechazó el pedido." | null,
//       "creado_en": "2026-12-03T15:30:00Z",
//       "resuelto_en": null | "2026-12-03T16:00:00Z",
//       "nota": null | "Transferencia SPEI…",
//       "pedido": { "id_publico": "01jd…", "folio": "7KQ2M9XA" | null },
//       "plaza": { "nombre": "Durango" }
//     }
import { esObjeto } from '../../configuracion/lectura';
import type { PedirALaAdministracion, ResultadoDeLaAdministracion } from '../api';

/** Las rutas y los campos del contrato, en un solo lugar para ajustarlo. */
export const CONTRATO_DE_LOS_REEMBOLSOS = {
  ruta: 'reembolsos',
  resolucion: 'resolucion',
  reintento: 'reintento',
  nota: 'nota',
} as const;

const ESTADOS = ['pendiente', 'reembolsado', 'fallido'] as const;
const RAZONES = ['efectivo', 'sin_respuesta', 'fallido'] as const;
const METODOS = ['tarjeta', 'efectivo'] as const;

export type EstadoDelReembolso = (typeof ESTADOS)[number];
/** Por qué espera: se pagó en OXXO, la pasarela no respondió, o la pasarela lo rechazó. */
export type RazonDelReembolso = (typeof RAZONES)[number];

/** Un reembolso como lo ve la administración. */
export interface ReembolsoPorAtender {
  id_publico: string;
  estado: EstadoDelReembolso;
  /** null ya atendido. */
  razon: RazonDelReembolso | null;
  /** En pesos, con sus decimales, tal como llega. */
  monto: string;
  metodo: (typeof METODOS)[number];
  motivo: string | null;
  /** Instante ISO 8601 en UTC. */
  creado_en: string;
  resuelto_en: string | null;
  nota: string | null;
  pedido: { id_publico: string; folio: string | null };
  plaza: { nombre: string };
}

/** GET de los reembolsos que esperan. */
export async function consultarReembolsos(
  pedir: PedirALaAdministracion,
): Promise<ResultadoDeLaAdministracion<ReembolsoPorAtender[]>> {
  const resultado = await pedir<unknown>(CONTRATO_DE_LOS_REEMBOLSOS.ruta);
  if (!resultado.ok) {
    return resultado;
  }
  const filas =
    esObjeto(resultado.datos) && Array.isArray(resultado.datos.reembolsos) ? resultado.datos.reembolsos : null;
  const reembolsos = filas?.map(leerReembolso) ?? null;
  // Una respuesta fuera del contrato no se pinta a medias: cuenta como falla del servidor.
  return reembolsos && reembolsos.every((fila) => fila !== null)
    ? { ok: true, datos: reembolsos as ReembolsoPorAtender[] }
    : { ok: false, motivo: 'servidor' };
}

/** POST de la resolución a mano, con la nota de cómo se devolvió el dinero (pago-E27). */
export async function resolverReembolso(
  pedir: PedirALaAdministracion,
  idPublico: string,
  nota: string,
): Promise<ResultadoDeLaAdministracion<ReembolsoPorAtender>> {
  const { ruta, resolucion } = CONTRATO_DE_LOS_REEMBOLSOS;
  return conElReembolso(
    await pedir<unknown>(`${ruta}/${encodeURIComponent(idPublico)}/${resolucion}`, {
      metodo: 'POST',
      cuerpo: { [CONTRATO_DE_LOS_REEMBOLSOS.nota]: nota },
    }),
  );
}

/** POST del reintento en la pasarela, con la misma llave de idempotencia (pago-E26). */
export async function reintentarReembolso(
  pedir: PedirALaAdministracion,
  idPublico: string,
): Promise<ResultadoDeLaAdministracion<ReembolsoPorAtender>> {
  const { ruta, reintento } = CONTRATO_DE_LOS_REEMBOLSOS;
  return conElReembolso(
    await pedir<unknown>(`${ruta}/${encodeURIComponent(idPublico)}/${reintento}`, { metodo: 'POST' }),
  );
}

function conElReembolso(
  resultado: ResultadoDeLaAdministracion<unknown>,
): ResultadoDeLaAdministracion<ReembolsoPorAtender> {
  if (!resultado.ok) {
    return resultado;
  }
  const reembolso = esObjeto(resultado.datos) ? leerReembolso(resultado.datos.reembolso) : null;
  return reembolso ? { ok: true, datos: reembolso } : { ok: false, motivo: 'servidor' };
}

const MONTO = /^\d+\.\d{2}$/;

function esUno<T extends string>(valor: unknown, de: readonly T[]): valor is T {
  return typeof valor === 'string' && (de as readonly string[]).includes(valor);
}

function textoONulo(valor: unknown): valor is string | null {
  return valor === null || typeof valor === 'string';
}

/** El pedido y la plaza del reembolso, tal como llegan, o null si no son del contrato. */
function leerPedidoYPlaza(datos: Record<string, unknown>): Pick<ReembolsoPorAtender, 'pedido' | 'plaza'> | null {
  const { pedido, plaza } = datos;
  if (
    !esObjeto(pedido) ||
    typeof pedido.id_publico !== 'string' ||
    !textoONulo(pedido.folio) ||
    !esObjeto(plaza) ||
    typeof plaza.nombre !== 'string'
  ) {
    return null;
  }
  return { pedido: { id_publico: pedido.id_publico, folio: pedido.folio }, plaza: { nombre: plaza.nombre } };
}

/** En qué va, por qué espera, cuánto y con qué se pagó, tal como llegan, o null si no son del contrato. */
function leerElDinero(
  datos: Record<string, unknown>,
): Pick<ReembolsoPorAtender, 'estado' | 'razon' | 'monto' | 'metodo'> | null {
  const { estado, razon, monto, metodo } = datos;
  if (
    !esUno(estado, ESTADOS) ||
    !(razon === null || esUno(razon, RAZONES)) ||
    typeof monto !== 'string' ||
    !MONTO.test(monto) ||
    !esUno(metodo, METODOS)
  ) {
    return null;
  }
  return { estado, razon, monto, metodo };
}

/** El reembolso tal como llega, o null si no es del contrato. */
function leerReembolso(datos: unknown): ReembolsoPorAtender | null {
  if (
    !esObjeto(datos) ||
    typeof datos.id_publico !== 'string' ||
    typeof datos.creado_en !== 'string' ||
    !textoONulo(datos.motivo) ||
    !textoONulo(datos.resuelto_en) ||
    !textoONulo(datos.nota)
  ) {
    return null;
  }
  const dinero = leerElDinero(datos);
  const pedidoYPlaza = leerPedidoYPlaza(datos);
  if (!dinero || !pedidoYPlaza) {
    return null;
  }
  return {
    id_publico: datos.id_publico,
    ...dinero,
    motivo: datos.motivo,
    creado_en: datos.creado_en,
    resuelto_en: datos.resuelto_en,
    nota: datos.nota,
    ...pedidoYPlaza,
  };
}
