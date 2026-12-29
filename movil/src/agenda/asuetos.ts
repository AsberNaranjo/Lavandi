// Los días de asueto de la lavandería del socio (agenda-E14 a E16; C-310; NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3,
// Módulo B #6): la lista de hoy en adelante y abrir o cerrar un día. El contrato es el del comentario de
// servidor/app/Http/Controllers/Api/AsuetosDeLaLavanderiaController.php.
import { CONTRATO_DE_LA_LAVANDERIA_DEL_SOCIO } from '../alta-lavanderias/api';
import { pedirConEstado, type Falla, type Resultado } from '../configuracion/api';
import { esObjeto, todas } from '../configuracion/lectura';

/** Un día de asueto: su fecha en la zona de la plaza, su nombre, y si la lavandería decidió abrir. */
export interface AsuetoDeLaLavanderia {
  fecha: string;
  nombre: string;
  abre: boolean;
}

/**
 * Por qué no se pudo abrir o cerrar un día: la falla de la app, o el 409 de cerrar un día con pedidos, con el mensaje
 * del servidor ("No se puede cerrar: ya tienes 2 pedido(s) con recolección ese día.").
 */
export type FallaDelAsueto = Falla | { ok: false; motivo: 'con-pedidos'; mensaje: string };

const FECHA = /^\d{4}-\d{2}-\d{2}$/;

function rutaDeLosAsuetos(idPublico: string): string {
  return `${CONTRATO_DE_LA_LAVANDERIA_DEL_SOCIO.ruta}/${encodeURIComponent(idPublico)}/asuetos`;
}

function leerAsueto(valor: unknown): AsuetoDeLaLavanderia | null {
  if (
    !esObjeto(valor) ||
    typeof valor.fecha !== 'string' ||
    !FECHA.test(valor.fecha) ||
    typeof valor.nombre !== 'string' ||
    typeof valor.abre !== 'boolean'
  ) {
    return null;
  }
  return { fecha: valor.fecha, nombre: valor.nombre, abre: valor.abre };
}

/** GET de sus días de asueto, de hoy en adelante por un año, en orden (agenda-E14). */
export async function consultarAsuetosDeLaLavanderia(
  token: string,
  idPublico: string,
): Promise<Resultado<AsuetoDeLaLavanderia[]>> {
  const { resultado } = await pedirConEstado<unknown>(rutaDeLosAsuetos(idPublico), { metodo: 'GET', token });
  if (!resultado.ok) {
    return resultado;
  }
  const asuetos = esObjeto(resultado.datos) ? todas(resultado.datos.asuetos, leerAsueto) : null;
  // Una respuesta fuera del contrato no se pinta a medias: cuenta como falla del servidor.
  return asuetos ? { ok: true, datos: asuetos } : { ok: false, motivo: 'servidor' };
}

/** PUT de un día: abre en true para abrirlo, en false para volver a cerrarlo (agenda-E15 y E16). */
export async function decidirAsueto(
  token: string,
  idPublico: string,
  fecha: string,
  abre: boolean,
): Promise<{ ok: true; datos: AsuetoDeLaLavanderia } | FallaDelAsueto> {
  const { resultado, estado } = await pedirConEstado<unknown>(`${rutaDeLosAsuetos(idPublico)}/${fecha}`, {
    metodo: 'PUT',
    cuerpo: { abre },
    token,
  });
  if (!resultado.ok) {
    return estado === 409 && resultado.motivo === 'servidor' && resultado.mensaje
      ? { ok: false, motivo: 'con-pedidos', mensaje: resultado.mensaje }
      : resultado;
  }
  const asueto = esObjeto(resultado.datos) ? leerAsueto(resultado.datos.asueto) : null;
  return asueto ? { ok: true, datos: asueto } : { ok: false, motivo: 'servidor' };
}
