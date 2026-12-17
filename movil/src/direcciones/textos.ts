// Los textos del paso de la dirección del pedido y de la dirección nueva (openspec/changes/direcciones), juntos para
// revisarlos en un solo lugar. Los de la dirección nueva siguen el tablero "Dirección nueva" de la Propuesta 5
// corregida (C-233), con los campos de DD-135, punto 6: calle, número, colonia y municipio. El municipio se elige de la
// lista del territorio y la colonia se sugiere por el código postal, que se pide y no se exige (C-238,
// direcciones-E17, E19 y E20; decisión 29 del acta del 2026-11-20).
import { MENSAJES, mensajeGeneral } from '../acceso/mensajes';
import { DERECHOS_DE_OPENSTREETMAP } from '../mapa-alterno/pagina';
import type { Direccion, FallaDelAlta, MotivoDeRechazo, Municipio, Rechazo } from './api';

export const TEXTOS_DE_DIRECCIONES = {
  // El paso de la dirección, con el tablero "Dirección (3 de 4)" de la Propuesta 5 corregida.
  tituloDeLaRecogida: '¿Dónde recogemos?',
  favoritas: 'Tus direcciones favoritas',
  // Las que guardó o usó sin marcarlas como favoritas: salen del servidor y siguen ahí en otro pedido, también después
  // de cerrar y abrir la app (C-297; direcciones-E30). No entran a las favoritas (direcciones-E08).
  usadasAntes: 'Usadas antes',
  sinFavoritas: 'Todavía no tienes direcciones favoritas.',
  cargandoFavoritas: 'Cargando tus direcciones…',
  agregarOtra: 'Agregar otra dirección',
  agregarUna: 'Agregar una dirección',
  entrega: 'Entrega',
  mismaDireccion: 'Entregar en la misma dirección',
  tituloDeLaEntrega: '¿Dónde la entregamos?',
  faltaLaRecogida: 'Elige la dirección de recogida para continuar.',
  faltaLaEntrega: 'Elige la dirección de entrega para continuar.',
  // La dirección nueva.
  tituloDeLaNueva: 'Nueva dirección',
  escribirla: 'Escribirla',
  enElMapa: 'En el mapa',
  calle: 'Calle',
  numero: 'Número',
  numeroInterior: 'Número interior (opcional)',
  codigoPostal: 'Código postal (opcional)',
  colonia: 'Colonia',
  municipio: 'Municipio',
  referencias: 'Referencias (opcional)',
  // En el mapa solo la colonia es obligatoria (direcciones-E04): las demás pueden venir llenas por el pin, o no.
  calleEnElMapa: 'Calle (opcional)',
  numeroEnElMapa: 'Número (opcional)',
  municipioEnElMapa: 'Municipio (opcional)',
  // El municipio, de la lista del territorio (direcciones-E17). Sin lista, no hay campo de texto libre: el servidor
  // rechazaría un municipio que no es del catálogo (direcciones-E18).
  elegirMunicipio: 'Elige tu municipio',
  cargandoMunicipios: 'Cargando los municipios…',
  buscarMunicipio: 'Buscar municipio',
  municipiosNoDisponibles: 'No pudimos cargar la lista de municipios. Intenta de nuevo o marca la dirección en el mapa.',
  // En el mapa el municipio es opcional: la dirección se guarda sin él.
  municipiosNoDisponiblesEnElMapa: 'No pudimos cargar la lista de municipios. Puedes guardar la dirección sin él.',
  intentarDeNuevo: 'Intentar de nuevo',
  // La colonia, de la lista de su código postal, o escrita a mano (direcciones-E19 y E20).
  elegirColonia: 'Elige tu colonia',
  buscarColonia: 'Buscar colonia',
  noApareceMiColonia: 'No aparece mi colonia',
  elegirDeLaLista: 'Elegir de la lista de colonias',
  buscandoColonias: 'Buscando las colonias…',
  sinColoniasDelCodigoPostal: 'No encontramos colonias con ese código postal. Escríbela.',
  // Sin escenario propio: el catálogo ayuda y no bloquea.
  coloniasNoDisponibles: 'No pudimos buscar las colonias de ese código postal. Escríbela.',
  instruccionDelMapa: 'Mueve el mapa para dejar el pin sobre tu puerta.',
  // Las señas del pin (C-291; direcciones-E25): la app las pide cuando el pin se asienta y llena la dirección; la
  // persona la revisa y la corrige. Si no llegan, no se dice nada: la persona escribe (direcciones-E27).
  buscandoLaDireccionDelPin: 'Buscando la dirección del pin…',
  llenamosLoQueEncontramos: 'Llenamos lo que encontramos; revísalo.',
  // Las sugerencias mientras se escribe la calle (C-292; direcciones-E21 y E22): la lista bajo la calle, y lo que se
  // dice mientras llegan las señas de la elegida. Si no hay, no se dice nada: la persona escribe (direcciones-E23).
  sugerencias: 'Sugerencias de dirección',
  buscandoLaDireccionElegida: 'Buscando la dirección elegida…',
  // Sin escenario propio: sin permiso de ubicación, o sin ubicación, el mapa no tiene dónde abrirse.
  sinUbicacionParaElMapa: 'Sin tu ubicación no podemos abrir el mapa. Puedes escribir la dirección.',
  buscandoTuUbicacion: 'Buscando tu ubicación…',
  // La favorita lleva su nombre (direcciones-E06).
  guardarComoFavorita: 'Guardar como favorita',
  nombreDeLaFavorita: 'Nombre',
  guardar: 'Guardar dirección',
  // La escrita que no se encontró, o el servicio que no respondió: se ofrece el mapa (direcciones-E03).
  noEncontrada: 'No encontramos la dirección. Márcala en el mapa.',
  sinGeocodificacion: 'No pudimos buscar la dirección. Márcala en el mapa o inténtalo más tarde.',
  marcarlaEnElMapa: 'Marcarla en el mapa',
} as const;

/**
 * La atribución de los datos de la sugerencia, por su fuente (direcciones-E25). La de OpenStreetMap la pide su política
 * de uso: los datos son suyos, con licencia ODbL (grado E, operations.osmfoundation.org/policies/nominatim/, consultada
 * el 2026-12-14, SIN VERIFICAR). La de Google, sus condiciones al mostrar sus datos sin su mapa (grado E, SIN VERIFICAR:
 * se revisa con la llave, DD-072). Con otra fuente, ninguna.
 */
export const ATRIBUCION_DE_LA_SUGERENCIA: Record<string, { texto: string; enlace?: string }> = {
  openstreetmap: {
    texto: 'Datos de la dirección: © colaboradores de OpenStreetMap',
    enlace: DERECHOS_DE_OPENSTREETMAP,
  },
  google: { texto: 'Datos de la dirección: Google Maps' },
};

/**
 * La atribución bajo la lista de sugerencias, por su fuente (direcciones-E21): OpenStreetMap por su licencia, y Google
 * porque sus condiciones la piden al mostrar sus sugerencias sin su mapa (grado E, SIN VERIFICAR; DD-072).
 */
export const ATRIBUCION_DE_LAS_SUGERENCIAS: Record<string, string> = {
  openstreetmap: '© colaboradores de OpenStreetMap',
  google: 'Con la tecnología de Google',
};

/** Los campos de la dirección nueva, en el orden del formulario, como se nombran en el resumen de lo que hay que revisar. */
const CAMPOS_DEL_RESUMEN: [campo: string, nombre: string][] = [
  ['calle', 'Calle'],
  ['numero_exterior', 'Número'],
  ['numero_interior', 'Número interior'],
  ['codigo_postal', 'Código postal'],
  ['colonia', 'Colonia'],
  ['municipio', 'Municipio'],
  ['referencias', 'Referencias'],
  ['alias', 'Nombre de la favorita'],
];

/**
 * Lo que se dice junto al botón cuando el servidor rechazó campos de la dirección: "No se guardó. Revisa: Colonia y
 * Nombre de la favorita." Sin campos rechazados, nada. El error de cada campo sigue junto a él (direcciones-E02).
 */
export function resumenDeLosErrores(errores: Record<string, string[]>): string | undefined {
  const nombres = CAMPOS_DEL_RESUMEN.filter(([campo]) => (errores[campo]?.length ?? 0) > 0).map(([, nombre]) => nombre);
  if (nombres.length === 0) {
    return undefined;
  }
  const enLista = nombres.length === 1 ? nombres[0] : `${nombres.slice(0, -1).join(', ')} y ${nombres[nombres.length - 1]}`;
  return `No se guardó. Revisa: ${enLista}.`;
}

/** Un municipio de la lista con su estado, que distingue a Matamoros, Coahuila: "Torreón, Coahuila de Zaragoza". */
export function municipioEnTexto({ nombre, estado }: Municipio): string {
  return `${nombre}, ${estado.nombre}`;
}

/** Las fallas del alta después de las cuales se ofrece marcar la dirección en el mapa (direcciones-E03). */
export function ofreceElMapa(falla: FallaDelAlta): boolean {
  return falla.motivo === 'no-encontrada' || falla.motivo === 'sin-geocodificacion';
}

/**
 * El mensaje general de un alta que no salió. Los errores de cada campo (422) van junto al campo (direcciones-E02);
 * aquí, solo si alguno es de un campo que la pantalla no muestra. Sin conexión o con el servidor caído, sin escenario
 * propio: los mensajes generales de la app.
 */
export function mensajeDelAlta(falla: FallaDelAlta, camposVisibles: readonly string[]): string | undefined {
  switch (falla.motivo) {
    case 'no-encontrada':
      return TEXTOS_DE_DIRECCIONES.noEncontrada;
    case 'sin-geocodificacion':
      return TEXTOS_DE_DIRECCIONES.sinGeocodificacion;
    case 'invalido':
      return mensajeGeneral(falla, camposVisibles);
    case 'sin-conexion':
      return MENSAJES.sinConexion;
    default:
      return MENSAJES.servidor;
  }
}

// El aviso de una recogida o una entrega que el servidor rechazó, por su motivo (direcciones-E11 y E12).
const AVISOS_DE_RECHAZO: Record<string, string> = {
  fuera_de_la_zona_de_servicio: 'Esta dirección está fuera de la zona de servicio. Elige otra.',
  fuera_de_la_plaza_de_la_lavanderia: 'Esta lavandería no da servicio en esa dirección. Elige otra.',
};

/** El aviso de una dirección rechazada; con un motivo que la app no conoce, el mensaje del servidor. */
export function avisoDeRechazo({ motivo, mensaje }: Rechazo): string {
  return AVISOS_DE_RECHAZO[motivo] ?? mensaje ?? MENSAJES.servidor;
}

// Bajo una "Usada antes" que no sirve para la lavandería del pedido, por su motivo (direcciones-E31).
const POR_QUE_NO_SIRVE: Record<string, string> = {
  fuera_de_la_zona_de_servicio: 'Está fuera de la zona de servicio.',
  fuera_de_la_plaza_de_la_lavanderia: 'Esta lavandería no da servicio aquí.',
};

/** Por qué una "Usada antes" no sirve para la lavandería; con un motivo que la app no conoce, uno general. */
export function porQueNoSirve(motivo: MotivoDeRechazo): string {
  return POR_QUE_NO_SIRVE[motivo] ?? 'No sirve para esta lavandería.';
}

/** Las señas de una dirección guardada o de la copia que guardó un pedido (resumen-y-confirmacion). */
type Senas = Pick<Direccion, 'calle' | 'numero_exterior' | 'numero_interior' | 'colonia'>;

/** La calle con sus números: "Calle Ejemplo 123, int. 4". Sin calle ni número, null. */
function calleConNumeros({ calle, numero_exterior, numero_interior }: Senas): string | null {
  const calleYNumero = [calle, numero_exterior].filter(Boolean).join(' ');
  if (!calleYNumero) {
    return null;
  }
  return numero_interior ? `${calleYNumero}, int. ${numero_interior}` : calleYNumero;
}

/** Las señas: "Calle Ejemplo 123, int. 4, Centro". La colonia siempre está (direcciones-E02). */
export function senasEnTexto(direccion: Senas): string {
  return [calleConNumeros(direccion), direccion.colonia].filter(Boolean).join(', ');
}

/** El municipio y las referencias, si los tiene: "Durango, Dgo. · Portón gris". */
export function complementoEnTexto({ municipio, referencias }: Pick<Direccion, 'municipio' | 'referencias'>): string {
  return [municipio, referencias].filter(Boolean).join(' · ');
}
