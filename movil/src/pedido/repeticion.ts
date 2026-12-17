// Repetir un pedido del historial (openspec/changes/historial-y-calificacion, historial-E05 e historial-E19 a E23;
// NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #13, "opción de repetir pedido"). El servidor dice qué se copia
// del pedido, solo lo que sigue valiendo hoy (GET /api/pedidos/{id_publico}/repeticion; su contrato está en
// servidor/app/Http/Controllers/Api/RepeticionesController.php), y la app pide el perfil de la lavandería para tener sus
// servicios y sus precios de hoy. Con eso arma el pedido en curso (repetirPedido() en pedidoEnCurso.ts) y la persona
// sigue el recorrido normal: el servicio con lo que lleva, una fecha y una hora nuevas, la dirección, el resumen con el
// precio de hoy y el pago. Nada del pedido original se cobra ni se reusa sin pasar por ahí: la repetición no trae
// precios, ni ventana, ni folio.
//
// Qué se copia y desde qué estados es la lectura provisional de DD-107 (BR-25); la DD sigue abierta. Como las demás
// consultas, nunca lanza: devuelve un resultado.
import { pedirConEstado, type Falla } from '../configuracion/api';
import { esObjeto, todas } from '../configuracion/lectura';
import { leerDireccion, type Direccion } from '../direcciones/api';
import { consultarPerfil, type PerfilDeLavanderia } from '../perfil/api';
import type { ParaQueEsLaDireccion } from './pedidoEnCurso';
import { leerPrenda, type PrendaElegida } from './prendas';

/** El contrato con el servidor, en un solo lugar para ajustarlo: GET <ruta>/<id_publico>/<repeticion>. */
export const CONTRATO_DE_LA_REPETICION = {
  ruta: 'pedidos',
  repeticion: 'repeticion',
  clave: 'repeticion',
  // El 409 de un pedido que todavía no termina.
  sinTerminar: 'pedido_sin_terminar',
} as const;

/** Una prenda del pedido que salió del catálogo: no se copia, se avisa (historial-E19). */
export interface PrendaQueYaNoEsta {
  nombre: string;
  variante: string;
  piezas: number;
}

/**
 * Por qué una dirección del pedido ya no sirve para la lavandería (historial-E20): se borró, o ya no cae en su zona de
 * servicio. Otro motivo que llegue se conserva tal cual.
 */
export type PorQueYaNoSirve =
  | 'direccion_borrada'
  | 'fuera_de_la_zona_de_servicio'
  | 'fuera_de_la_plaza_de_la_lavanderia'
  | (string & {});

/** Lo que se copia del pedido, con los nombres de campo del servidor. */
export interface RepeticionDelPedido {
  lavanderia: { id_publico: string; nombre: string; recibe_pedidos: boolean };
  servicio: { codigo: string; nombre: string; se_ofrece: boolean };
  /** Los kilos aproximados de otras prendas del pedido, o null si no llevó. */
  kilos: number | null;
  /** Las que siguen en el catálogo, como hoy las da, con sus piezas. */
  prendas: PrendaElegida[];
  prendas_que_ya_no_estan: PrendaQueYaNoEsta[];
  recogida: Direccion | null;
  entrega: Direccion | null;
  entrega_en_la_recogida: boolean;
  direcciones_que_ya_no_sirven: Record<ParaQueEsLaDireccion, PorQueYaNoSirve | null>;
}

/**
 * Por qué no se armó la repetición, además de las fallas generales: el pedido no existe o es de otra cuenta (404), o
 * todavía no termina (409, con el mensaje del servidor).
 */
export type FallaDeLaRepeticion =
  | Falla
  | { ok: false; motivo: 'no-encontrado' }
  | { ok: false; motivo: 'sin-terminar'; mensaje: string };

/** GET de lo que se copia del pedido de la cuenta, con la sesión. */
export async function consultarRepeticion(
  token: string,
  idPublico: string,
): Promise<{ ok: true; datos: RepeticionDelPedido } | FallaDeLaRepeticion> {
  const { ruta, repeticion, clave, sinTerminar } = CONTRATO_DE_LA_REPETICION;
  const { resultado, estado } = await pedirConEstado<unknown>(
    `${ruta}/${encodeURIComponent(idPublico)}/${repeticion}`,
    { metodo: 'GET', token },
  );
  if (!resultado.ok) {
    if (estado === 404) {
      return { ok: false, motivo: 'no-encontrado' };
    }
    if (estado === 409 && resultado.motivo === 'servidor' && resultado.motivoDelServidor === sinTerminar) {
      return { ok: false, motivo: 'sin-terminar', mensaje: resultado.mensaje ?? '' };
    }
    return resultado;
  }
  const leida = esObjeto(resultado.datos) ? leerRepeticion(resultado.datos[clave]) : null;
  // Una respuesta fuera del contrato no se usa a medias: cuenta como falla del servidor.
  return leida ? { ok: true, datos: leida } : { ok: false, motivo: 'servidor' };
}

/**
 * Lo que necesita el pedido en curso para repetir: lo que se copia y el perfil de hoy de la lavandería. Si la lavandería
 * ya no recibe pedidos, no pide su perfil: la pantalla lo dice y ofrece elegir otra (historial-E21).
 */
export type RepeticionArmada =
  | { ok: true; repeticion: RepeticionDelPedido; lavanderia: PerfilDeLavanderia | null }
  | FallaDeLaRepeticion;

export async function armarRepeticion(token: string, idPublico: string): Promise<RepeticionArmada> {
  const repeticion = await consultarRepeticion(token, idPublico);
  if (!repeticion.ok) {
    return repeticion;
  }
  if (!repeticion.datos.lavanderia.recibe_pedidos) {
    return { ok: true, repeticion: repeticion.datos, lavanderia: null };
  }
  const perfil = await consultarPerfil(token, repeticion.datos.lavanderia.id_publico);
  return perfil.ok ? { ok: true, repeticion: repeticion.datos, lavanderia: perfil.datos } : perfil;
}

function leerRepeticion(datos: unknown): RepeticionDelPedido | null {
  if (!esObjeto(datos) || !esObjeto(datos.lavanderia) || !esObjeto(datos.servicio)) {
    return null;
  }
  const { lavanderia, servicio } = datos;
  const prendas = todas(datos.prendas, leerPrendaElegida);
  const yaNoEstan = todas(datos.prendas_que_ya_no_estan, leerPrendaQueYaNoEsta);
  const recogida = direccionOVacia(datos.recogida);
  const entrega = direccionOVacia(datos.entrega);
  const motivos = esObjeto(datos.direcciones_que_ya_no_sirven) ? datos.direcciones_que_ya_no_sirven : null;
  const kilos = datos.kilos === null ? null : typeof datos.kilos === 'string' ? Number(datos.kilos) : Number.NaN;
  if (
    typeof lavanderia.id_publico !== 'string' ||
    typeof lavanderia.nombre !== 'string' ||
    typeof lavanderia.recibe_pedidos !== 'boolean' ||
    typeof servicio.codigo !== 'string' ||
    typeof servicio.nombre !== 'string' ||
    typeof servicio.se_ofrece !== 'boolean' ||
    !prendas ||
    !yaNoEstan ||
    recogida === undefined ||
    entrega === undefined ||
    typeof datos.entrega_en_la_recogida !== 'boolean' ||
    !motivos ||
    !textoOVacio(motivos.recogida) ||
    !textoOVacio(motivos.entrega) ||
    (kilos !== null && !Number.isFinite(kilos))
  ) {
    return null;
  }
  return {
    lavanderia: { id_publico: lavanderia.id_publico, nombre: lavanderia.nombre, recibe_pedidos: lavanderia.recibe_pedidos },
    servicio: { codigo: servicio.codigo, nombre: servicio.nombre, se_ofrece: servicio.se_ofrece },
    kilos,
    prendas,
    prendas_que_ya_no_estan: yaNoEstan,
    recogida,
    entrega,
    entrega_en_la_recogida: datos.entrega_en_la_recogida,
    direcciones_que_ya_no_sirven: {
      recogida: (motivos.recogida as string | null) ?? null,
      entrega: (motivos.entrega as string | null) ?? null,
    },
  };
}

function leerPrendaElegida(fila: unknown): PrendaElegida | null {
  const prenda = esObjeto(fila) ? leerPrenda(fila.prenda) : null;
  return prenda && esObjeto(fila) && esPiezas(fila.piezas) ? { prenda, piezas: fila.piezas } : null;
}

function leerPrendaQueYaNoEsta(fila: unknown): PrendaQueYaNoEsta | null {
  if (!esObjeto(fila) || typeof fila.nombre !== 'string' || typeof fila.variante !== 'string' || !esPiezas(fila.piezas)) {
    return null;
  }
  return { nombre: fila.nombre, variante: fila.variante, piezas: fila.piezas };
}

function esPiezas(valor: unknown): valor is number {
  return typeof valor === 'number' && Number.isInteger(valor) && valor > 0;
}

// Una dirección o null; undefined si no es del contrato.
function direccionOVacia(valor: unknown): Direccion | null | undefined {
  return valor === null ? null : (leerDireccion(valor) ?? undefined);
}

function textoOVacio(valor: unknown): boolean {
  return valor === null || typeof valor === 'string';
}
