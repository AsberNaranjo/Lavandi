// Los avisos masivos de la administración en la app (F-D07; NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #7,
// "Envío segmentado o global para promociones o mantenimiento."; administracion-app-E42 a E44, E95 y E96): los avisos enviados,
// a cuántos le llegaría un aviso y mandar uno nuevo, con título y texto, a todos los teléfonos registrados o a un grupo:
// un papel (usuarios, socios lavandería, socios repartidores), una plaza o los dos. Es la lectura provisional de DD-113
// (recomendación de Claude; la DD sigue abierta).
//
// El contrato es el del comentario de servidor/app/Http/Controllers/Api/Administracion/AvisosMasivosController.php,
// copiado aquí:
//
//     GET  /api/administracion/avisos-masivos           200 { "avisos": [ <aviso>, … ] }, del más reciente al más antiguo
//     GET  /api/administracion/avisos-masivos/alcance?papel=..&plaza=..
//                                                       200 { "cuentas", "telefonos" }; 422 con el error del campo
//     POST /api/administracion/avisos-masivos           { "titulo", "mensaje", "papel", "plaza", "clave_de_envio" }
//                                                       → 201 { "aviso": <aviso> }, con "cuentas" y "destinatarios" en
//                                                       null; 200 con el que ya salió si la clave se repite; 422 con
//                                                       el error de cada campo, y no sale nada
//
//     <aviso> = { "titulo", "mensaje", "enviado_en" (en UTC), "enviado_por_esta_cuenta" (true o false: el correo de
//               otra cuenta de administración no sale), "segmento": { "papel", "plaza" } (null: todos),
//               "cuentas" y "destinatarios" (a cuántas cuentas y teléfonos salió; null mientras sigue en la cola, y la
//               app dice "En cola") }
//
// Las reglas (obligatorios, topes, papel y plaza válidos) las aplica el servidor, con la misma clase que el panel
// (App\Avisos\CreacionDeAvisoMasivo; ADR-0022, decisión 9): la app no valida por su cuenta, manda lo que se escribió y
// muestra el error 422 de cada campo junto a él. Los topes de aquí solo dicen, bajo cada campo, cuántos caracteres
// lleva de su tope. Las plazas son las de GET /api/administracion/plazas (src/administracion/repartidores/api.ts).
//
// Va sobre el cliente de la administración (src/administracion/api.ts), que pone el token y borra la sesión con un 401.
// Como las demás consultas, nunca lanza: devuelve un Resultado. Una respuesta fuera del contrato no se pinta a medias:
// cuenta como falla del servidor.
import { esObjeto, numero, numeroOVacio } from '../../configuracion/lectura';
import type { PedirALaAdministracion, ResultadoDeLaAdministracion } from '../api';

/** La ruta y los campos de los avisos masivos, bajo /api/administracion, en un solo lugar para ajustarlos. */
export const CONTRATO_DE_LOS_AVISOS = {
  avisos: 'avisos-masivos',
  alcance: 'avisos-masivos/alcance',
  titulo: 'titulo',
  mensaje: 'mensaje',
  papel: 'papel',
  plaza: 'plaza',
  claveDeEnvio: 'clave_de_envio',
} as const;

/** Los topes del título y del texto, en caracteres, los de CreacionDeAvisoMasivo (administracion-E23). */
export const TOPE_DEL_TITULO = 255;
export const TOPE_DEL_MENSAJE = 1000;

/** Los papeles a los que se manda un aviso, como los nombra la API (App\Avisos\SegmentoDelAviso::PAPELES). */
export const PAPELES = ['usuario', 'lavanderia', 'repartidor'] as const;
export type Papel = (typeof PAPELES)[number];

/** A quién va un aviso: un papel y una plaza, por su nombre; null en cualquiera de los dos es "todos". */
export interface Segmento {
  papel: Papel | null;
  plaza: string | null;
}

/** Un aviso masivo enviado, como sale en las rutas. */
export interface AvisoMasivo {
  titulo: string;
  mensaje: string;
  /** Cuándo lo mandaron, en UTC (ISO 8601). */
  enviado_en: string;
  /** Si lo mandó la cuenta de la sesión; false si lo mandó otra cuenta de administración. */
  enviado_por_esta_cuenta: boolean;
  /** A quién iba. */
  segmento: Segmento;
  /** A cuántas cuentas salió; null mientras sigue en la cola, o si salió antes de que se contaran. */
  cuentas: number | null;
  /** A cuántos teléfonos salió; null mientras sigue en la cola. */
  destinatarios: number | null;
}

/** A cuántas cuentas y teléfonos le llegaría un aviso. */
export interface Alcance {
  cuentas: number;
  telefonos: number;
}

/** Lo que se escribe en un aviso nuevo, como se manda. */
export interface AvisoNuevo extends Partial<Segmento> {
  titulo: string;
  mensaje: string;
  /** La que la pantalla genera para este aviso y repite si lo vuelve a mandar (administracion-app-E96). */
  claveDeEnvio?: string;
}

type Resultado<T> = ResultadoDeLaAdministracion<T>;

const FUERA_DEL_CONTRATO = { ok: false, motivo: 'servidor' } as const;

/** GET avisos-masivos: los enviados, del más reciente al más antiguo, en su orden (administracion-app-E43). */
export async function consultarAvisos(pedir: PedirALaAdministracion): Promise<Resultado<AvisoMasivo[]>> {
  const resultado = await pedir<unknown>(CONTRATO_DE_LOS_AVISOS.avisos);
  if (!resultado.ok) {
    return resultado;
  }
  const filas = esObjeto(resultado.datos) ? resultado.datos.avisos : undefined;
  const avisos = Array.isArray(filas) ? filas.map(leerAviso) : null;
  return avisos && avisos.every(esAviso) ? { ok: true, datos: avisos } : FUERA_DEL_CONTRATO;
}

/** GET avisos-masivos/alcance con el papel y la plaza elegidos; sin ninguno, todos (administracion-app-E95). */
export async function consultarAlcance(
  pedir: PedirALaAdministracion,
  { papel, plaza }: Segmento,
): Promise<Resultado<Alcance>> {
  const consulta = new URLSearchParams();
  if (papel) {
    consulta.set(CONTRATO_DE_LOS_AVISOS.papel, papel);
  }
  if (plaza) {
    consulta.set(CONTRATO_DE_LOS_AVISOS.plaza, plaza);
  }
  const deLaConsulta = consulta.toString();
  const resultado = await pedir<unknown>(
    deLaConsulta ? `${CONTRATO_DE_LOS_AVISOS.alcance}?${deLaConsulta}` : CONTRATO_DE_LOS_AVISOS.alcance,
  );
  if (!resultado.ok) {
    return resultado;
  }
  const cuentas = esObjeto(resultado.datos) ? numero(resultado.datos.cuentas) : null;
  const telefonos = esObjeto(resultado.datos) ? numero(resultado.datos.telefonos) : null;
  return cuentas !== null && telefonos !== null ? { ok: true, datos: { cuentas, telefonos } } : FUERA_DEL_CONTRATO;
}

/**
 * POST avisos-masivos con el título y el texto como se escribieron (el servidor les quita los espacios de los
 * extremos), el papel y la plaza elegidos y la clave de envío (administracion-app-E42, E44 y E96). Solo se llama
 * después de que la persona confirma a cuántos sale. Con el 201 o, si la clave ya se usó para este aviso, con el 200,
 * el aviso salió una sola vez.
 */
export async function mandarAviso(pedir: PedirALaAdministracion, aviso: AvisoNuevo): Promise<Resultado<AvisoMasivo>> {
  const contrato = CONTRATO_DE_LOS_AVISOS;
  const resultado = await pedir<unknown>(contrato.avisos, {
    metodo: 'POST',
    cuerpo: {
      [contrato.titulo]: aviso.titulo,
      [contrato.mensaje]: aviso.mensaje,
      [contrato.papel]: aviso.papel ?? null,
      [contrato.plaza]: aviso.plaza ?? null,
      ...(aviso.claveDeEnvio ? { [contrato.claveDeEnvio]: aviso.claveDeEnvio } : {}),
    },
  });
  if (!resultado.ok) {
    return resultado;
  }
  const guardado = esObjeto(resultado.datos) ? leerAviso(resultado.datos.aviso) : null;
  return esAviso(guardado) ? { ok: true, datos: guardado } : FUERA_DEL_CONTRATO;
}

/**
 * Una clave de envío nueva, para un aviso: única para la cuenta en la práctica, sin depender de la criptografía del
 * motor de JavaScript. No es un secreto: solo evita que el mismo aviso salga dos veces.
 */
export function claveDeEnvioNueva(): string {
  const azar = () => Math.random().toString(36).slice(2, 10);
  return `${Date.now().toString(36)}-${azar()}-${azar()}`;
}

// Un aviso leído campo por campo; null si no es del contrato.
function leerAviso(valor: unknown): AvisoMasivo | null {
  if (
    !esObjeto(valor) ||
    typeof valor.titulo !== 'string' ||
    typeof valor.mensaje !== 'string' ||
    typeof valor.enviado_en !== 'string' ||
    Number.isNaN(Date.parse(valor.enviado_en)) ||
    typeof valor.enviado_por_esta_cuenta !== 'boolean'
  ) {
    return null;
  }
  const destinatarios = numeroOVacio(valor.destinatarios);
  const cuentas = numeroOVacio(valor.cuentas);
  const segmento = leerSegmento(valor.segmento);
  if (destinatarios === undefined || cuentas === undefined || segmento === null) {
    return null;
  }
  return {
    titulo: valor.titulo,
    mensaje: valor.mensaje,
    enviado_en: valor.enviado_en,
    enviado_por_esta_cuenta: valor.enviado_por_esta_cuenta,
    segmento,
    cuentas,
    destinatarios,
  };
}

function leerSegmento(valor: unknown): Segmento | null {
  if (!esObjeto(valor)) {
    return null;
  }
  const { papel, plaza } = valor;
  const papelValido = papel === null || (typeof papel === 'string' && (PAPELES as readonly string[]).includes(papel));
  if (!papelValido || !(plaza === null || typeof plaza === 'string')) {
    return null;
  }
  return { papel: papel as Papel | null, plaza };
}

function esAviso(aviso: AvisoMasivo | null): aviso is AvisoMasivo {
  return aviso !== null;
}
