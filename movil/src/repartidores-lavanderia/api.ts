// Los repartidores de la lavandería del socio (repartidor-E50 a E52; C-320, fuera del contrato): verlos y registrar uno.
// El contrato de la API es el del comentario de
// servidor/app/Http/Controllers/Api/RepartidoresDeLaLavanderiaController.php. Nunca lanza: devuelve un Resultado.
import { CONTRATO_DE_LA_LAVANDERIA_DEL_SOCIO } from '../alta-lavanderias/api';
import { pedir, type Resultado } from '../configuracion/api';
import { esObjeto, todas } from '../configuracion/lectura';
import { formularioDelRegistro, type DatosDelRegistro } from '../repartidor/api';

export interface RepartidorPropio {
  id_publico: string;
  nombre: string | null;
  telefono: string | null;
  tipo_vehiculo: string;
  /** pendiente, activo o suspendido. */
  estado: string;
}

function ruta(lavanderia: string): string {
  return `${CONTRATO_DE_LA_LAVANDERIA_DEL_SOCIO.ruta}/${encodeURIComponent(lavanderia)}/repartidores`;
}

function leerRepartidor(valor: unknown): RepartidorPropio | null {
  if (
    !esObjeto(valor) ||
    typeof valor.id_publico !== 'string' ||
    typeof valor.tipo_vehiculo !== 'string' ||
    typeof valor.estado !== 'string'
  ) {
    return null;
  }
  return {
    id_publico: valor.id_publico,
    nombre: typeof valor.nombre === 'string' ? valor.nombre : null,
    telefono: typeof valor.telefono === 'string' ? valor.telefono : null,
    tipo_vehiculo: valor.tipo_vehiculo,
    estado: valor.estado,
  };
}

/** GET de los suyos, por nombre, sin los de baja (repartidor-E51). */
export async function consultarMisRepartidores(token: string, lavanderia: string): Promise<Resultado<RepartidorPropio[]>> {
  const resultado = await pedir<unknown>(ruta(lavanderia), { metodo: 'GET', token });
  if (!resultado.ok) {
    return resultado;
  }
  const repartidores = esObjeto(resultado.datos) ? todas(resultado.datos.repartidores, leerRepartidor) : null;
  return repartidores ? { ok: true, datos: repartidores } : { ok: false, motivo: 'servidor' };
}

/** POST en multipart, con los datos del registro del repartidor; queda pendiente de la administración (repartidor-E50). */
export async function registrarMiRepartidor(
  token: string,
  lavanderia: string,
  datos: DatosDelRegistro,
): Promise<Resultado<unknown>> {
  return pedir<unknown>(ruta(lavanderia), { metodo: 'POST', token, formulario: formularioDelRegistro(datos) });
}
