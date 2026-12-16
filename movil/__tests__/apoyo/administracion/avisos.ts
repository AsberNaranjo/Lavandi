// Apoyo de las pruebas de los avisos masivos en la app (F-D07; administracion-app-E42 a E44, E95 y E96). No es una prueba: Jest no
// lo corre como tal (testPathIgnorePatterns en package.json). Es el manejador que la prueba registra en el servidor
// simulado de la administración (__tests__/apoyo/administracion.ts), con el contrato del comentario de
// servidor/app/Http/Controllers/Api/Administracion/AvisosMasivosController.php:
//
// - GET /administracion/avisos-masivos: 200 con los avisos, del más reciente al más antiguo;
// - GET /administracion/avisos-masivos/alcance?papel=..&plaza=..: 200 con las cuentas y los teléfonos del grupo, o 422
//   con el error de papel o de plaza;
// - POST /administracion/avisos-masivos con titulo, mensaje, papel, plaza y clave_de_envio: 201 con el aviso guardado,
//   que sale en cola ("cuentas" y "destinatarios": null); 200 con el que ya se guardó si la clave se repite con el
//   mismo aviso; o 422 con el error de cada campo y los mensajes de App\Avisos\CreacionDeAvisoMasivo, y entonces no
//   guarda nada. Como el servidor, toma el título y el texto sin los espacios de los extremos, cuenta los caracteres
//   como mb_strlen e ignora cualquier otro campo;
// - GET /administracion/plazas: las plazas activas, como las da la API del alta del repartidor.
//
// El grupo es papel × plaza, la lectura provisional de DD-113. Las cuentas con teléfono son de prueba
// (CUENTAS_CON_TELEFONO), y a cuántas le llega se cuenta con ellas. Los datos son de prueba, con los textos de la
// imagen 36 de la Propuesta 06. Cada instante sale de una hora del teléfono, como lo manda la API: en UTC.
import { copia, respuesta, type Peticion, type ServidorDeLaAdministracion } from '../administracion';

type Papel = 'usuario' | 'lavanderia' | 'repartidor';

/** A quién iba un aviso: null en cualquiera de los dos es "todos". */
export interface SegmentoGuardado {
  papel: Papel | null;
  plaza: string | null;
}

/** Un aviso como sale en la API. */
export interface AvisoGuardado {
  titulo: string;
  mensaje: string;
  enviado_en: string;
  enviado_por_esta_cuenta: boolean;
  segmento: SegmentoGuardado;
  cuentas: number | null;
  destinatarios: number | null;
}

export const RUTA_DE_LOS_AVISOS = '/administracion/avisos-masivos';
export const RUTA_DEL_ALCANCE = '/administracion/avisos-masivos/alcance';
export const RUTA_DE_LAS_PLAZAS = '/administracion/plazas';

/** Los topes y los mensajes de App\Avisos\CreacionDeAvisoMasivo. */
export const TOPE_DEL_TITULO = 255;
export const TOPE_DEL_MENSAJE = 1000;
export const MENSAJES = {
  sinTitulo: 'Escribe el título.',
  tituloLargo: `El título no puede pasar de ${TOPE_DEL_TITULO} caracteres.`,
  sinTexto: 'Escribe el texto.',
  textoLargo: `El texto no puede pasar de ${TOPE_DEL_MENSAJE} caracteres.`,
  papel: 'Elige a quién le llega: usuarios, socios lavandería, socios repartidores, o todas las cuentas.',
  plaza: 'Esa plaza no está entre las activas.',
  claveUsada: 'Esta clave de envío ya se usó con otro aviso.',
} as const;

/** Las plazas activas del servidor simulado, por nombre. */
export const DURANGO = 'Durango de prueba';
export const LA_LAGUNA = 'La Laguna de prueba';
export const PLAZAS = [DURANGO, LA_LAGUNA];

/**
 * Las cuentas con teléfono del servidor simulado, con su papel y su plaza: dos usuarios, una lavandería y un repartidor.
 * Con ellas, a todas les llega a 4 cuentas y 5 teléfonos; a los usuarios, a 2 y 3; a Durango, a 2 y 3; a los
 * repartidores de La Laguna, a 1 y 1.
 */
export const CUENTAS_CON_TELEFONO: { papel: Papel; plaza: string; telefonos: number }[] = [
  { papel: 'usuario', plaza: DURANGO, telefonos: 2 },
  { papel: 'usuario', plaza: LA_LAGUNA, telefonos: 1 },
  { papel: 'lavanderia', plaza: DURANGO, telefonos: 1 },
  { papel: 'repartidor', plaza: LA_LAGUNA, telefonos: 1 },
];

const PAPELES: Papel[] = ['usuario', 'lavanderia', 'repartidor'];

const GLOBAL: SegmentoGuardado = { papel: null, plaza: null };

/** Un instante, en UTC, de ese día y esa hora del teléfono (el mes va de 1 a 12). */
export function instante(anio: number, mes: number, dia: number, hora: number, minuto: number): string {
  return new Date(anio, mes - 1, dia, hora, minuto).toISOString();
}

/** El más reciente: lo mandó la cuenta de la sesión, a todos, y sigue en la cola. */
export const EN_COLA: AvisoGuardado = {
  titulo: 'Aviso de prueba: mantenimiento',
  mensaje: 'Texto de prueba del aviso de mantenimiento.',
  enviado_en: instante(2026, 11, 24, 10, 30),
  enviado_por_esta_cuenta: true,
  segmento: GLOBAL,
  cuentas: null,
  destinatarios: null,
};

/** Ya contado: salió a dos cuentas de usuario de Durango, en tres teléfonos. Lo mandó otra cuenta de administración. */
export const CONTADO: AvisoGuardado = {
  titulo: 'Aviso de prueba: promoción',
  mensaje: 'Texto de prueba del aviso de promoción.',
  enviado_en: instante(2026, 11, 20, 18, 5),
  enviado_por_esta_cuenta: false,
  segmento: { papel: 'usuario', plaza: DURANGO },
  cuentas: 2,
  destinatarios: 3,
};

/** El más antiguo, ya contado, de antes de que se contaran las cuentas: salió a dos teléfonos. */
export const EL_PRIMERO: AvisoGuardado = {
  titulo: 'Aviso de prueba 1',
  mensaje: 'Texto de prueba del primer aviso.',
  enviado_en: instante(2026, 11, 12, 9, 15),
  enviado_por_esta_cuenta: true,
  segmento: GLOBAL,
  cuentas: null,
  destinatarios: 2,
};

/** Los avisos del servidor, en el orden en que se guardaron, del más antiguo al más reciente. */
export const AVISOS: AvisoGuardado[] = [EL_PRIMERO, CONTADO, EN_COLA];

/** A cuántas cuentas y teléfonos le llega un aviso a ese grupo, con las cuentas de prueba. */
export function alcanceDe({ papel, plaza }: SegmentoGuardado): { cuentas: number; telefonos: number } {
  const delGrupo = CUENTAS_CON_TELEFONO.filter(
    (cuenta) => (papel === null || cuenta.papel === papel) && (plaza === null || cuenta.plaza === plaza),
  );
  return { cuentas: delGrupo.length, telefonos: delGrupo.reduce((suma, { telefonos }) => suma + telefonos, 0) };
}

/** Los avisos masivos del servidor simulado, con los que la app mandó. */
export class AvisosDelServidor {
  private readonly guardados: AvisoGuardado[];

  private readonly porClave = new Map<string, AvisoGuardado>();

  constructor(iniciales: AvisoGuardado[]) {
    this.guardados = copia(iniciales);
  }

  /** Los avisos guardados, del más reciente al más antiguo, como los da GET avisos-masivos. */
  enviados(): AvisoGuardado[] {
    return [...this.guardados].sort((uno, otro) => Date.parse(otro.enviado_en) - Date.parse(uno.enviado_en));
  }

  /** Cuántos avisos tiene guardados. */
  cuantos(): number {
    return this.guardados.length;
  }

  /** Guarda un aviso como si la cuenta de la sesión ya lo hubiera mandado, con su clave. */
  yaMandado(cuerpo: Record<string, unknown>): void {
    this.crear(cuerpo);
  }

  readonly manejador = ({ metodo, ruta, cuerpo }: Peticion): unknown => {
    const [camino, deLaConsulta = ''] = ruta.split('?');
    if (metodo === 'GET' && camino === RUTA_DE_LAS_PLAZAS) {
      return respuesta(200, { plazas: PLAZAS.map((nombre) => ({ nombre })) });
    }
    if (metodo === 'GET' && camino === RUTA_DEL_ALCANCE) {
      const consulta = new URLSearchParams(deLaConsulta);
      const grupo = this.grupoDe(consulta.get('papel'), consulta.get('plaza'));
      return 'errores' in grupo ? invalido(grupo.errores) : respuesta(200, alcanceDe(grupo.segmento));
    }
    if (camino !== RUTA_DE_LOS_AVISOS || deLaConsulta !== '') {
      return undefined;
    }
    if (metodo === 'GET') {
      return respuesta(200, { avisos: this.enviados() });
    }
    if (metodo === 'POST') {
      return this.crear(cuerpo);
    }
    return undefined;
  };

  // La creación de CreacionDeAvisoMasivo: valida, guarda el aviso de la cuenta de la sesión y lo deja en cola; con una
  // clave ya usada para el mismo aviso, devuelve ese con un 200.
  private crear(cuerpo: unknown) {
    const datos = (cuerpo ?? {}) as Record<string, unknown>;
    const titulo = recortado(datos.titulo);
    const mensaje = recortado(datos.mensaje);
    const errores: Record<string, string[]> = {};
    const errorDelTitulo = errorDe(titulo, TOPE_DEL_TITULO, MENSAJES.sinTitulo, MENSAJES.tituloLargo);
    if (errorDelTitulo) {
      errores.titulo = [errorDelTitulo];
    }
    const errorDelTexto = errorDe(mensaje, TOPE_DEL_MENSAJE, MENSAJES.sinTexto, MENSAJES.textoLargo);
    if (errorDelTexto) {
      errores.mensaje = [errorDelTexto];
    }
    if (Object.keys(errores).length > 0) {
      return invalido(errores);
    }
    const grupo = this.grupoDe(datos.papel, datos.plaza);
    if ('errores' in grupo) {
      return invalido(grupo.errores);
    }
    const clave = typeof datos.clave_de_envio === 'string' ? datos.clave_de_envio : null;
    const previo = clave === null ? undefined : this.porClave.get(clave);
    if (previo) {
      const elMismo =
        previo.titulo === titulo &&
        previo.mensaje === mensaje &&
        previo.segmento.papel === grupo.segmento.papel &&
        previo.segmento.plaza === grupo.segmento.plaza;
      return elMismo ? respuesta(200, { aviso: previo }) : invalido({ clave_de_envio: [MENSAJES.claveUsada] });
    }
    const aviso: AvisoGuardado = {
      titulo: titulo as string,
      mensaje: mensaje as string,
      enviado_en: new Date().toISOString(),
      enviado_por_esta_cuenta: true,
      segmento: grupo.segmento,
      cuentas: null,
      destinatarios: null,
    };
    this.guardados.push(aviso);
    if (clave !== null) {
      this.porClave.set(clave, aviso);
    }
    return respuesta(201, { aviso });
  }

  // El papel y la plaza como CreacionDeAvisoMasivo::segmento(): vacíos o null, "todos".
  private grupoDe(papel: unknown, plaza: unknown): { segmento: SegmentoGuardado } | { errores: Record<string, string[]> } {
    const elPapel = recortado(papel);
    const laPlaza = recortado(plaza);
    if (elPapel !== null && !(PAPELES as unknown[]).includes(elPapel)) {
      return { errores: { papel: [MENSAJES.papel] } };
    }
    if (laPlaza !== null && !PLAZAS.includes(laPlaza as string)) {
      return { errores: { plaza: [MENSAJES.plaza] } };
    }
    return { segmento: { papel: elPapel as Papel | null, plaza: laPlaza as string | null } };
  }
}

function invalido(errores: Record<string, string[]>) {
  return respuesta(422, { message: Object.values(errores)[0][0], errors: errores });
}

// Como TrimStrings y ConvertEmptyStringsToNull de Laravel: el texto sin los espacios de los extremos, y vacío, null.
function recortado(valor: unknown): unknown {
  if (typeof valor !== 'string') {
    return valor ?? null;
  }
  const texto = valor.trim();
  return texto === '' ? null : texto;
}

function errorDe(valor: unknown, tope: number, falta: string, largo: string): string | undefined {
  if (valor === null) {
    return falta;
  }
  return typeof valor === 'string' && Array.from(valor).length > tope ? largo : undefined;
}

/**
 * Registra los avisos del servidor en cada prueba del archivo, con los iniciales que diga la prueba. Devuelve los de la
 * prueba en curso.
 */
export function usarLosAvisos(
  servidor: () => ServidorDeLaAdministracion,
  iniciales: AvisoGuardado[] = AVISOS,
): () => AvisosDelServidor {
  let avisos: AvisosDelServidor;
  beforeEach(() => {
    avisos = new AvisosDelServidor(iniciales);
    servidor().agregar(avisos.manejador);
  });
  return () => avisos;
}

function cuerposMandados(servidor: ServidorDeLaAdministracion): Record<string, unknown>[] {
  return servidor
    .peticiones()
    .filter(({ metodo, ruta }) => metodo === 'POST' && ruta === RUTA_DE_LOS_AVISOS)
    .map(({ cuerpo }) => (cuerpo ?? {}) as Record<string, unknown>);
}

/** Los avisos que la app mandó: el cuerpo de cada POST avisos-masivos, en orden, sin su clave de envío. */
export function avisosMandados(servidor: ServidorDeLaAdministracion): unknown[] {
  return cuerposMandados(servidor).map(({ clave_de_envio: _clave, ...aviso }) => aviso);
}

/** Las claves de envío que la app mandó, una por POST avisos-masivos, en orden. */
export function clavesMandadas(servidor: ServidorDeLaAdministracion): unknown[] {
  return cuerposMandados(servidor).map(({ clave_de_envio: clave }) => clave);
}

/** Cuántas veces la app pidió la lista. */
export function consultasDeLaLista(servidor: ServidorDeLaAdministracion): number {
  return servidor.peticiones().filter(({ metodo, ruta }) => metodo === 'GET' && ruta === RUTA_DE_LOS_AVISOS).length;
}

/** Las consultas del alcance que hizo la app, con su consulta, en orden. */
export function consultasDelAlcance(servidor: ServidorDeLaAdministracion): string[] {
  return servidor
    .peticiones()
    .filter(({ metodo, ruta }) => metodo === 'GET' && ruta.startsWith(RUTA_DEL_ALCANCE))
    .map(({ ruta }) => ruta.slice(RUTA_DEL_ALCANCE.length));
}
