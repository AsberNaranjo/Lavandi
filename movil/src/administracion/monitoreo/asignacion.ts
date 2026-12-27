// La asignación de un pedido activo a un repartidor desde el monitoreo de la administración (NSV-2026-001-v8.pdf:18:
// ANEXO A, Sección A.3, Módulo C #2, sin asignación automática; :19, Módulo D #4; C-260; repartidor-E38 a E40). El
// contrato está en el comentario de servidor/app/Http/Controllers/Api/Administracion/AsignacionDelMonitoreoController.php:
//
//     GET  /api/administracion/monitoreo/{id_publico}/repartidores
//          200 { "pedido": { …el pedido del monitoreo… }, "repartidores": [ … ] }: los activos de la plaza del pedido
//     POST /api/administracion/monitoreo/{id_publico}/asignacion     { "repartidor": "<id_publico>" }
//          200 { "pedido": { …con "repartidor.asignacion" en "ofrecido"… } }
//          422 en "repartidor" (no es uno de la lista) · 409 (el pedido ya no se asigna, o el repartidor dejó de operar)
//          · 404 (el pedido no existe o no está pagado)
//
// Va sobre el cliente de la administración (src/administracion/api.ts), que atiende el 401. Como las demás consultas,
// nunca lanza: devuelve un Resultado. Una respuesta fuera del contrato cuenta como falla del servidor.
import type { Href } from 'expo-router';

import { CAMPO_DEL_REPARTIDOR, leerLaAsignacion, type AsignacionDelPedido } from '../../asignacion/api';
import { esObjeto } from '../../configuracion/lectura';
import type { PedirALaAdministracion, ResultadoDeLaAdministracion } from '../api';
import { leerPedidoDelMonitoreo, RUTA_DEL_MONITOREO, type PedidoDelMonitoreo } from './api';

const FUERA_DEL_CONTRATO = { ok: false, motivo: 'servidor' } as const;

/** La pantalla de la asignación de un pedido del monitoreo, por su id_publico. */
export function rutaDeLaAsignacion(idPublico: string): Href {
  return { pathname: '/administracion/asignacion/[id]', params: { id: idPublico } };
}

function rutaDelPedido(idPublico: string): string {
  return `${RUTA_DEL_MONITOREO}/${encodeURIComponent(idPublico)}`;
}

/** GET del pedido con los repartidores que se le pueden asignar (repartidor-E38). */
export async function consultarLaAsignacionDelMonitoreo(
  pedir: PedirALaAdministracion,
  idPublico: string,
): Promise<ResultadoDeLaAdministracion<AsignacionDelPedido<PedidoDelMonitoreo>>> {
  const resultado = await pedir<unknown>(`${rutaDelPedido(idPublico)}/repartidores`);
  if (!resultado.ok) {
    return resultado;
  }
  const asignacion = leerLaAsignacion(resultado.datos, leerPedidoDelMonitoreo);
  return asignacion ? { ok: true, datos: asignacion } : FUERA_DEL_CONTRATO;
}

/** POST de la asignación del pedido a ese repartidor, o su reasignación (repartidor-E38 a E40). */
export async function asignarDesdeElMonitoreo(
  pedir: PedirALaAdministracion,
  idPublico: string,
  repartidor: string,
): Promise<ResultadoDeLaAdministracion<PedidoDelMonitoreo>> {
  const resultado = await pedir<unknown>(`${rutaDelPedido(idPublico)}/asignacion`, {
    metodo: 'POST',
    cuerpo: { [CAMPO_DEL_REPARTIDOR]: repartidor },
  });
  if (!resultado.ok) {
    return resultado;
  }
  const pedido = esObjeto(resultado.datos) ? leerPedidoDelMonitoreo(resultado.datos.pedido) : null;
  return pedido ? { ok: true, datos: pedido } : FUERA_DEL_CONTRATO;
}
