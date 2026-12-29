// La API del Módulo C, del socio repartidor (openspec/changes/repartidor/design.md, "Contrato de la API"; el mismo
// contrato de los comentarios de servidor/app/Http/Controllers/Api/RepartidorController.php,
// PedidosDelRepartidorController.php y HistorialDelRepartidorController.php). Como las demás consultas, nunca lanza:
// devuelve un Resultado.
//
// El registro es público y va en multipart, porque lleva la foto; abre la sesión como el registro del usuario. Lo demás
// va con la sesión de una cuenta de repartidor. El perfil responde en cualquier estado; los pedidos, el historial y las
// estadísticas, solo si el repartidor opera: uno pendiente o suspendido recibe 403 con su estado (repartidor-E03 y E06).
import type { SesionNueva } from '../acceso/api';
import { leerVentana, type Ventana } from '../agenda/api';
import { pedir, pedirConEstado, type Falla, type Resultado } from '../configuracion/api';
import { agregarFoto } from '../configuracion/foto-del-formulario';
import { esObjeto, fotoFirmada, type FotoFirmada } from '../configuracion/lectura';
import { formularioDeLaRecoleccion, leerFotosDelPaso, type FotosDelPaso } from '../estados/fotosDeEvidencia';
import {
  leerPedidoEntregado,
  leerPromedioDeCalificaciones,
  type PedidoEntregado,
  type PromedioDeCalificaciones,
} from '../historial-lavanderia/api';
import { leerCliente, leerPunto, type ClienteDelPedido, type Punto } from '../atencion/api';
import { leerDireccionDelPedido, type DireccionDelPedido } from '../pedido/api';

/** El contrato con el servidor, en un solo lugar para ajustarlo. */
export const CONTRATO_DEL_REPARTIDOR = {
  /** POST, sin sesión y en multipart: { token, usuario, repartidor } (repartidor-E01 y E02). */
  registro: 'repartidor/registro',
  /** GET: { "<clave>": PerfilDelRepartidor }, en cualquier estado. */
  perfil: 'repartidor/perfil',
  clave: 'repartidor',
  /** GET: { "<lista>": PedidoDelRepartidor[] }, de la recolección más próxima a la más lejana (repartidor-E10). */
  pedidos: 'repartidor/pedidos',
  lista: 'pedidos',
  /** GET pedidos/<cerrados>: los que rechazó y los que su dueño canceló, del último al primero (repartidor-E56). */
  cerrados: 'cerrados',
  /** Lo que devuelven la lectura, aceptar y los botones: { "<pedido>": PedidoDelRepartidor }. */
  pedido: 'pedido',
  /** POST pedidos/<id_publico>/<aceptar>, sin cuerpo (repartidor-E15). */
  aceptar: 'aceptar',
  /** POST pedidos/<id_publico>/<rechazar>, con { "<motivo>": "…" }; 422 con errors.<motivo> (E16 y E17). */
  rechazar: 'rechazar',
  motivo: 'motivo',
  /**
   * POST pedidos/<id_publico>/<estado>, con { "<estado>": siguiente.estado }; con Recolectado y con Entregado, siempre
   * sus fotos, como "fotos[0]", "fotos[1]"… (C-257, C-263 y C-305; E24, E34 y E45).
   */
  estado: 'estado',
  /**
   * GET: { "<lista>": EntregaDelRepartidor[], "de_una_lavanderia": bool }, sus entregas completadas, de la más reciente
   * a la más antigua (E25), cada una con su "monto_de_la_entrega" (E26 y E46; provisional, C-318).
   */
  historial: 'repartidor/historial',
  /**
   * GET: { "entregas_del_dia": n, "entregas_de_la_semana": n, "ingreso_acumulado": "70.00", "entregas_sin_monto": n,
   * "de_una_lavanderia": bool } (E28, E29 y E46; provisional, C-318).
   */
  estadisticas: 'repartidor/estadisticas',
} as const;

/** Los campos del registro, con sus nombres en la API: los cinco datos del Módulo C #1 y la contraseña (ADR-0005). */
export const CAMPOS_DEL_REGISTRO = ['nombre', 'telefono', 'correo', 'password', 'foto', 'tipo_vehiculo'] as const;

/** El repartidor de la cuenta, como sale en el registro y en el perfil. */
export interface PerfilDelRepartidor {
  id_publico: string;
  nombre: string;
  telefono: string;
  correo: string;
  /** La URL firmada vence; al volver a pedir el perfil llega otra. null si no tiene. */
  foto: FotoFirmada | null;
  tipo_vehiculo: string;
  /** pendiente, activo o suspendido. */
  estado: string;
  /** true solo si está activo y con su plaza: ve y mueve pedidos. */
  puede_operar: boolean;
  /** La del alta; null mientras está pendiente. */
  plaza: { nombre: string } | null;
}

/** Lo que la persona manda al registrarse. */
export interface DatosDelRegistro {
  nombre: string;
  telefono: string;
  correo: string;
  password: string;
  tipo_vehiculo: string;
  /** La foto ya comprimida, en el teléfono; null si todavía no hay. */
  foto: { uri: string } | null;
}

/**
 * POST del registro, sin sesión y en multipart con la foto (repartidor-E01). Con el 201 llegan el token y la cuenta,
 * con el rol de repartidor, como en el registro del usuario: la sesión se abre igual. Sin alguno de los datos, el
 * servidor responde 422 con el error de cada campo y no crea la cuenta (repartidor-E02).
 */
export async function registrarRepartidor(datos: DatosDelRegistro): Promise<Resultado<SesionNueva>> {
  const resultado = await pedir<unknown>(CONTRATO_DEL_REPARTIDOR.registro, {
    metodo: 'POST',
    formulario: formularioDelRegistro(datos),
  });
  if (!resultado.ok) {
    return resultado;
  }
  const { datos: cuerpo } = resultado;
  // Una respuesta fuera del contrato no abre una sesión a medias: cuenta como falla del servidor.
  if (
    !esObjeto(cuerpo) ||
    typeof cuerpo.token !== 'string' ||
    !esObjeto(cuerpo.usuario) ||
    typeof cuerpo.usuario.id_publico !== 'string' ||
    typeof cuerpo.usuario.correo !== 'string'
  ) {
    return { ok: false, motivo: 'servidor' };
  }
  const { usuario } = cuerpo;
  return {
    ok: true,
    datos: {
      token: cuerpo.token,
      usuario: {
        id_publico: usuario.id_publico as string,
        correo: usuario.correo as string,
        rol: typeof usuario.rol === 'string' ? usuario.rol : null,
      },
    },
  };
}

// Los datos en un formulario multipart. Los textos van como se escribieron; la foto, con sus bytes, como la arma
// src/configuracion/foto-del-formulario.ts. Sin foto, no va: el servidor dice que falta.
export function formularioDelRegistro({ foto, ...textos }: DatosDelRegistro): FormData {
  const formulario = new FormData();
  for (const [campo, valor] of Object.entries(textos)) {
    formulario.append(campo, valor);
  }
  if (foto) {
    agregarFoto(formulario, 'foto', foto);
  }
  return formulario;
}

/** GET del perfil del repartidor de la cuenta, con su estado y si ya opera (repartidor-E01 y E03). */
export async function consultarPerfilDelRepartidor(token: string): Promise<Resultado<PerfilDelRepartidor>> {
  const resultado = await pedir<unknown>(CONTRATO_DEL_REPARTIDOR.perfil, { metodo: 'GET', token });
  if (!resultado.ok) {
    return resultado;
  }
  const perfil = esObjeto(resultado.datos) ? leerPerfil(resultado.datos[CONTRATO_DEL_REPARTIDOR.clave]) : null;
  // Una respuesta fuera del contrato no se pinta a medias: cuenta como falla del servidor.
  return perfil ? { ok: true, datos: perfil } : { ok: false, motivo: 'servidor' };
}

/** El perfil leído campo por campo; null si no es del contrato. */
function leerPerfil(datos: unknown): PerfilDelRepartidor | null {
  if (
    !esObjeto(datos) ||
    typeof datos.id_publico !== 'string' ||
    typeof datos.nombre !== 'string' ||
    typeof datos.telefono !== 'string' ||
    typeof datos.correo !== 'string' ||
    typeof datos.tipo_vehiculo !== 'string' ||
    typeof datos.estado !== 'string' ||
    typeof datos.puede_operar !== 'boolean'
  ) {
    return null;
  }
  const foto = datos.foto === null ? null : fotoFirmada(datos.foto);
  const plaza =
    datos.plaza === null ? null : esObjeto(datos.plaza) && typeof datos.plaza.nombre === 'string' ? datos.plaza : undefined;
  if (foto === null && datos.foto !== null) {
    return null;
  }
  if (plaza === undefined) {
    return null;
  }
  return {
    id_publico: datos.id_publico,
    nombre: datos.nombre,
    telefono: datos.telefono,
    correo: datos.correo,
    foto,
    tipo_vehiculo: datos.tipo_vehiculo,
    estado: datos.estado,
    puede_operar: datos.puede_operar,
    plaza: plaza === null ? null : { nombre: plaza.nombre as string },
  };
}

/** El estado operativo del pedido (ADR-0021), con el nombre de la app del repartidor: "En tránsito" en en_entrega. */
export interface EstadoOperativo {
  codigo: string;
  nombre: string;
}

/** El único botón que el repartidor puede tocar: el estado al que lleva y su texto (Módulo C #3). */
export interface PasoSiguiente {
  estado: string;
  boton: string;
  /** En Recolectado y en Entregado: las fotos que pide; null en los demás. */
  fotos: FotosDelPaso | null;
}

/** La lavandería del pedido, con su dirección; las partes pueden venir vacías en una lavandería de prueba. */
export interface LavanderiaDelPedido {
  id_publico: string;
  nombre: string;
  calle: string | null;
  numero: string | null;
  colonia: string | null;
  codigo_postal: string | null;
}

/**
 * Un pedido como lo ve el repartidor al que se le ofreció. De la cuenta que lo hizo, solo el nombre y el teléfono, y solo
 * en un pedido que aceptó y que sigue en curso (repartidor-E43). Sin montos (E26).
 */
export interface PedidoDelRepartidor {
  id_publico: string;
  folio: string;
  estado: EstadoOperativo;
  /** Su oferta: ofrecido mientras no responde, aceptado cuando la aceptó; null sin oferta. */
  oferta: string | null;
  /** Cuándo se le asignó, ISO 8601 en UTC; null si el servidor no lo manda. */
  ofrecido_en: string | null;
  /** true solo mientras la oferta espera su respuesta: la tarjeta ofrece Aceptar y Rechazar (repartidor-E15 y E16). */
  por_responder: boolean;
  /** null si no aceptó, si la lavandería todavía no acepta el pedido, entre Recolectado y Listo y tras Entregado. */
  siguiente: PasoSiguiente | null;
  /** La recolección, con la fecha y las horas ya en la hora de la plaza. */
  ventana: Ventana;
  /**
   * Mientras no lo acepta, de la recogida y la entrega solo vienen la colonia y el municipio; la dirección completa, en
   * el pedido que aceptó (M6 de la auditoría del 2026-12-07; C-263).
   */
  recogida: DireccionDelPedido;
  /** Sin entrega distinta, la misma de la recogida. */
  entrega: DireccionDelPedido;
  /** Si la entrega es la misma dirección completa de la recogida, como lo dice el servidor. */
  entrega_en_la_recogida: boolean;
  /** El punto de cada dirección, para abrirla en el mapa: solo en el pedido que aceptó; si no, null. */
  puntos: { recogida: Punto | null; entrega: Punto | null };
  /** El cliente, en el pedido que aceptó y que sigue en curso; si no, null (repartidor-E43). */
  cliente: ClienteDelPedido | null;
  lavanderia: LavanderiaDelPedido;
  /** Las fotos de evidencia del pedido, sin ruta ni URL: solo su tipo y su hora (repartidor-E23). */
  evidencias: { tipo: string; tomada_en: string }[];
}

/**
 * Por qué no salió una consulta o una acción del repartidor. Además de las fallas generales: el 403 del repartidor que
 * ya no opera, pendiente o suspendido (repartidor-E03 y E06), y el 409 de una acción que ya no es posible, los dos con
 * el mensaje del servidor. En los dos, el pedido no cambió.
 */
export type FallaDelRepartidor =
  | Falla
  | { ok: false; motivo: 'sin-acceso'; mensaje?: string }
  | { ok: false; motivo: 'conflicto'; mensaje?: string };

export type ResultadoDelRepartidor<T> = { ok: true; datos: T } | FallaDelRepartidor;

/** GET de sus pedidos en curso, la lista en tiempo real, con la sesión (repartidor-E10 y E11). */
export async function consultarPedidosDelRepartidor(
  token: string,
): Promise<ResultadoDelRepartidor<PedidoDelRepartidor[]>> {
  const { pedidos: ruta, lista } = CONTRATO_DEL_REPARTIDOR;
  const resultado = await pedirDelRepartidor(ruta, { metodo: 'GET', token });
  if (!resultado.ok) {
    return resultado;
  }
  const filas = esObjeto(resultado.datos) ? resultado.datos[lista] : null;
  const pedidos = Array.isArray(filas) ? filas.map(leerPedidoDelRepartidor) : null;
  // Una respuesta fuera del contrato no se pinta a medias: cuenta como falla del servidor.
  if (pedidos === null || !pedidos.every((pedido) => pedido !== null)) {
    return { ok: false, motivo: 'servidor' };
  }
  return { ok: true, datos: pedidos as PedidoDelRepartidor[] };
}

/** Un pedido que ya no lleva sin haberlo entregado (repartidor-E56): lo rechazó él, o lo canceló su dueño. */
export interface PedidoCerradoDelRepartidor {
  id_publico: string;
  folio: string;
  situacion: 'rechazado' | 'cancelado';
  /** El que él escribió al rechazar; null en el cancelado. */
  motivo: string | null;
  ventana: Ventana;
  lavanderia: { nombre: string };
}

/** GET de los que rechazó y los que su dueño canceló, del último al primero, con la sesión (repartidor-E56). */
export async function consultarCerradosDelRepartidor(
  token: string,
): Promise<ResultadoDelRepartidor<PedidoCerradoDelRepartidor[]>> {
  const { pedidos: ruta, lista, cerrados } = CONTRATO_DEL_REPARTIDOR;
  const resultado = await pedirDelRepartidor(`${ruta}/${cerrados}`, { metodo: 'GET', token });
  if (!resultado.ok) {
    return resultado;
  }
  const filas = esObjeto(resultado.datos) ? resultado.datos[lista] : null;
  const pedidos = Array.isArray(filas) ? filas.map(leerCerrado) : null;
  if (pedidos === null || !pedidos.every((pedido) => pedido !== null)) {
    return { ok: false, motivo: 'servidor' };
  }
  return { ok: true, datos: pedidos as PedidoCerradoDelRepartidor[] };
}

function leerCerrado(datos: unknown): PedidoCerradoDelRepartidor | null {
  if (
    !esObjeto(datos) ||
    typeof datos.id_publico !== 'string' ||
    typeof datos.folio !== 'string' ||
    (datos.situacion !== 'rechazado' && datos.situacion !== 'cancelado') ||
    !(datos.motivo === null || typeof datos.motivo === 'string') ||
    !esObjeto(datos.lavanderia) ||
    typeof datos.lavanderia.nombre !== 'string'
  ) {
    return null;
  }
  const ventana = leerVentana(datos.ventana);
  return ventana
    ? {
        id_publico: datos.id_publico,
        folio: datos.folio,
        situacion: datos.situacion,
        motivo: datos.motivo,
        ventana,
        lavanderia: { nombre: datos.lavanderia.nombre },
      }
    : null;
}

/** POST de aceptar la oferta que espera su respuesta (repartidor-E15). El estado del pedido no cambia. */
export function aceptarPedidoDelRepartidor(
  token: string,
  idPublico: string,
): Promise<ResultadoDelRepartidor<PedidoDelRepartidor>> {
  return mandarAccion(rutaDeLaAccion(idPublico, CONTRATO_DEL_REPARTIDOR.aceptar), { metodo: 'POST', token });
}

/**
 * POST de rechazar la oferta con su motivo, sin los espacios de las orillas (repartidor-E16). El servidor exige el
 * motivo y su largo máximo vive en su configuración: lo que no acepta lo dice con 422 en el campo (repartidor-E17). La
 * respuesta es la oferta rechazada, no el pedido, que deja de estar asignado a él.
 */
export async function rechazarPedidoDelRepartidor(
  token: string,
  idPublico: string,
  motivo: string,
): Promise<ResultadoDelRepartidor<null>> {
  const { rechazar, motivo: campo } = CONTRATO_DEL_REPARTIDOR;
  const resultado = await pedirDelRepartidor(rutaDeLaAccion(idPublico, rechazar), {
    metodo: 'POST',
    token,
    cuerpo: { [campo]: motivo.trim() },
  });
  if (!resultado.ok) {
    return resultado;
  }
  return esObjeto(resultado.datos) && esObjeto(resultado.datos.asignacion)
    ? { ok: true, datos: null }
    : { ok: false, motivo: 'servidor' };
}

/**
 * POST del botón del paso siguiente, con el estado al que lleva, tal como lo dio el servidor en "siguiente"
 * (repartidor-E19). Si ese ya no es el paso siguiente, o la oferta sigue sin aceptar, el servidor responde 409 y el
 * pedido no cambia (repartidor-E20). Recolectado y Entregado no salen de aquí: llevan sus fotos
 * (recolectarPedidoDelRepartidor() y entregarPedidoDelRepartidor()).
 */
export function marcarPasoDelRepartidor(
  token: string,
  idPublico: string,
  paso: Pick<PasoSiguiente, 'estado'>,
): Promise<ResultadoDelRepartidor<PedidoDelRepartidor>> {
  const { estado } = CONTRATO_DEL_REPARTIDOR;
  return mandarAccion(rutaDeLaAccion(idPublico, estado), { metodo: 'POST', token, cuerpo: { [estado]: paso.estado } });
}

/**
 * Una entrega de su historial: la del historial de la lavandería, sin el monto de esta, y con el monto de la entrega que
 * fijó el servidor cuando él aceptó el pedido, la tarifa por entrega de su plaza en pesos con dos decimales ("35.00");
 * null si la plaza no tenía tarifa (repartidor-E26 y E46; provisional, C-318).
 */
export interface EntregaDelRepartidor extends Omit<PedidoEntregado, 'monto'> {
  monto_de_la_entrega: string | null;
}

/** Su historial: sus entregas y si es repartidor de una lavandería, para decirle con quién acuerda su pago (E48). */
export interface HistorialDelRepartidor {
  entregas: EntregaDelRepartidor[];
  de_una_lavanderia: boolean;
}

/**
 * GET de su historial de entregas, con la sesión (repartidor-E25): las que él marcó Entregado, cada una con su folio, el
 * instante en UTC y su fecha en la de la plaza, con la misma forma del historial de la lavandería, y la calificación que
 * recibió él (E27; C-200; M12 de la auditoría del 2026-12-07). El servidor no da la que sigue en curso ni la de otro
 * repartidor. Cada una con su monto (E26); un servidor que todavía no lo manda cuenta como sin monto, y uno que no dice
 * si es de una lavandería, como que no lo es (E46 y E48).
 */
export async function consultarHistorialDelRepartidor(
  token: string,
): Promise<ResultadoDelRepartidor<HistorialDelRepartidor>> {
  const { historial, lista } = CONTRATO_DEL_REPARTIDOR;
  const resultado = await pedirDelRepartidor(historial, { metodo: 'GET', token });
  if (!resultado.ok) {
    return resultado;
  }
  const datos = esObjeto(resultado.datos) ? resultado.datos : null;
  const filas = datos ? datos[lista] : null;
  const entregas = Array.isArray(filas) ? filas.map(leerEntregaDelRepartidor) : null;
  const deUnaLavanderia = leerDeUnaLavanderia(datos);
  // Una respuesta fuera del contrato no se pinta a medias: cuenta como falla del servidor.
  if (entregas === null || !entregas.every((entrega) => entrega !== null) || deUnaLavanderia === null) {
    return { ok: false, motivo: 'servidor' };
  }
  return { ok: true, datos: { entregas: entregas as EntregaDelRepartidor[], de_una_lavanderia: deUnaLavanderia } };
}

// Una entrega del historial con su monto, o null si no es del contrato. El monto de la lavandería no le toca.
function leerEntregaDelRepartidor(datos: unknown): EntregaDelRepartidor | null {
  const entrega = leerPedidoEntregado(esObjeto(datos) ? { ...datos, monto: undefined } : datos);
  const monto = leerMontoOpcional(esObjeto(datos) ? datos.monto_de_la_entrega : undefined);
  if (entrega === null || monto === undefined) {
    return null;
  }
  return { ...entrega, monto_de_la_entrega: monto };
}

/**
 * Sus entregas completadas del día y de la semana, de lunes a domingo, en la zona horaria de su plaza, y su promedio. El
 * ingreso total acumulado, la suma de los montos de todas sus entregas desde su alta (E29), y cuántas quedaron sin monto
 * (E46); null y 0 con un servidor que todavía no los manda, y entonces no se muestran.
 */
export interface EstadisticasDelRepartidor extends PromedioDeCalificaciones {
  entregas_del_dia: number;
  entregas_de_la_semana: number;
  ingreso_acumulado: string | null;
  entregas_sin_monto: number;
  de_una_lavanderia: boolean;
}

/**
 * GET de sus estadísticas, con la sesión (repartidor-E28): las mismas entregas del historial, contadas por el servidor
 * en la hora de su plaza, y su ingreso total acumulado (E29; provisional, C-318).
 */
export async function consultarEstadisticasDelRepartidor(
  token: string,
): Promise<ResultadoDelRepartidor<EstadisticasDelRepartidor>> {
  const resultado = await pedirDelRepartidor(CONTRATO_DEL_REPARTIDOR.estadisticas, { metodo: 'GET', token });
  if (!resultado.ok) {
    return resultado;
  }
  const datos = resultado.datos;
  const promedio = leerPromedioDeCalificaciones(datos);
  if (!esObjeto(datos) || !esConteo(datos.entregas_del_dia) || !esConteo(datos.entregas_de_la_semana) || !promedio) {
    return { ok: false, motivo: 'servidor' };
  }
  const ingreso = leerMontoOpcional(datos.ingreso_acumulado);
  const sinMonto = datos.entregas_sin_monto === undefined ? 0 : datos.entregas_sin_monto;
  const deUnaLavanderia = leerDeUnaLavanderia(datos);
  if (ingreso === undefined || !esConteo(sinMonto) || deUnaLavanderia === null) {
    return { ok: false, motivo: 'servidor' };
  }
  return {
    ok: true,
    datos: {
      entregas_del_dia: datos.entregas_del_dia,
      entregas_de_la_semana: datos.entregas_de_la_semana,
      ...promedio,
      ingreso_acumulado: ingreso,
      entregas_sin_monto: sinMonto,
      de_una_lavanderia: deUnaLavanderia,
    },
  };
}

// Un monto del servidor: pesos con dos decimales, en texto ("35.00").
const MONTO = /^\d+\.\d{2}$/;

// Un monto que puede faltar: sin él, o en null, null; con él, del contrato; undefined si no lo es.
function leerMontoOpcional(valor: unknown): string | null | undefined {
  if (valor === undefined || valor === null) {
    return null;
  }
  return typeof valor === 'string' && MONTO.test(valor) ? valor : undefined;
}

// Si es repartidor de una lavandería: sin el dato, no; con él, sí o no; null si no es del contrato.
function leerDeUnaLavanderia(datos: Record<string, unknown> | null): boolean | null {
  const valor = datos?.de_una_lavanderia;
  if (valor === undefined) {
    return false;
  }
  return typeof valor === 'boolean' ? valor : null;
}

// Un conteo: un número entero, cero o más.
function esConteo(valor: unknown): valor is number {
  return typeof valor === 'number' && Number.isInteger(valor) && valor >= 0;
}

/** El estado del botón Entregado, que siempre lleva las fotos de la entrega (C-263 y C-305; repartidor-E23 y E45). */
export const ESTADO_ENTREGADO = 'entregado';

/**
 * POST de Recolectado con las fotos de lo que recolecta (C-257; repartidor-E34): en multipart, el estado y cada foto en
 * su lugar, "fotos[0]", "fotos[1]"…, ya comprimidas. El servidor guarda las fotos en el almacenamiento privado, ligadas
 * al pedido y sin URL pública, y marca Recolectado en la misma operación; sin fotos, con más que el máximo o con una
 * que no vale, responde 422 en "fotos" o en "fotos.N" y no guarda nada (repartidor-E35). Con el 409 o sin conexión,
 * el pedido tampoco cambia (repartidor-E36).
 */
export function recolectarPedidoDelRepartidor(
  token: string,
  idPublico: string,
  fotos: { uri: string }[],
): Promise<ResultadoDelRepartidor<PedidoDelRepartidor>> {
  const { estado } = CONTRATO_DEL_REPARTIDOR;
  return mandarAccion(rutaDeLaAccion(idPublico, estado), {
    metodo: 'POST',
    token,
    formulario: formularioDeLaRecoleccion(estado, fotos),
  });
}

/**
 * POST de Entregado con las fotos de la entrega, de una a tres (C-263 y C-305; repartidor-E23, E24 y E45): en multipart,
 * como Recolectado, el estado y cada foto en su lugar, "fotos[0]", "fotos[1]"…, ya comprimidas. El servidor las guarda
 * en el almacenamiento privado, ligadas al pedido y sin URL pública, en la misma operación que el cambio. Sin fotos, con
 * más que el máximo o con una que no acepta, lo dice con 422 en "fotos" o en "fotos.N", y entonces no guarda nada.
 */
export function entregarPedidoDelRepartidor(
  token: string,
  idPublico: string,
  fotos: { uri: string }[],
): Promise<ResultadoDelRepartidor<PedidoDelRepartidor>> {
  const { estado } = CONTRATO_DEL_REPARTIDOR;
  return mandarAccion(rutaDeLaAccion(idPublico, estado), {
    metodo: 'POST',
    token,
    formulario: formularioDeLaRecoleccion(estado, fotos, ESTADO_ENTREGADO),
  });
}

function rutaDeLaAccion(idPublico: string, accion: string): string {
  return `${CONTRATO_DEL_REPARTIDOR.pedidos}/${encodeURIComponent(idPublico)}/${accion}`;
}

// Una acción sobre un pedido: el servidor responde con el pedido en su estado nuevo.
async function mandarAccion(
  ruta: string,
  peticion: Parameters<typeof pedirConEstado>[1],
): Promise<ResultadoDelRepartidor<PedidoDelRepartidor>> {
  const resultado = await pedirDelRepartidor(ruta, peticion);
  if (!resultado.ok) {
    return resultado;
  }
  const pedido = esObjeto(resultado.datos) ? leerPedidoDelRepartidor(resultado.datos[CONTRATO_DEL_REPARTIDOR.pedido]) : null;
  // Una respuesta fuera del contrato no se pinta a medias: cuenta como falla del servidor.
  return pedido ? { ok: true, datos: pedido } : { ok: false, motivo: 'servidor' };
}

/**
 * Una petición a las rutas que piden que el repartidor opere: el 403 dice que ya no opera y el 409, que la acción ya no
 * es posible, los dos con el mensaje del servidor. Nunca lanza.
 */
export async function pedirDelRepartidor(
  ruta: string,
  peticion: Parameters<typeof pedirConEstado>[1],
): Promise<ResultadoDelRepartidor<unknown>> {
  const { resultado, estado } = await pedirConEstado<unknown>(ruta, peticion);
  if (resultado.ok) {
    return resultado;
  }
  const mensaje = 'mensaje' in resultado ? resultado.mensaje : undefined;
  if (estado === 403) {
    return { ok: false, motivo: 'sin-acceso', mensaje };
  }
  if (estado === 409) {
    return { ok: false, motivo: 'conflicto', mensaje };
  }
  return resultado;
}

/** Un pedido leído campo por campo, como lo dan todas las respuestas del repartidor; null si no es del contrato. */
export function leerPedidoDelRepartidor(datos: unknown): PedidoDelRepartidor | null {
  if (
    !esObjeto(datos) ||
    typeof datos.id_publico !== 'string' ||
    typeof datos.folio !== 'string' ||
    typeof datos.por_responder !== 'boolean' ||
    typeof datos.entrega_en_la_recogida !== 'boolean' ||
    !Array.isArray(datos.evidencias)
  ) {
    return null;
  }
  const estado = leerEstado(datos.estado);
  const oferta = datos.asignacion === null ? null : leerOferta(datos.asignacion);
  const siguiente = datos.siguiente === null ? null : leerPaso(datos.siguiente);
  const ventana = leerVentana(datos.ventana);
  const recogida = leerDireccionDelPedido(datos.recogida);
  const entrega = leerDireccionDelPedido(datos.entrega);
  const lavanderia = leerLavanderia(datos.lavanderia);
  const evidencias = datos.evidencias.map(leerEvidencia);
  const cliente = leerCliente(datos.cliente);
  if (
    cliente === undefined ||
    !estado ||
    oferta === undefined ||
    siguiente === undefined ||
    !ventana ||
    !recogida ||
    !entrega ||
    !lavanderia ||
    !evidencias.every((evidencia) => evidencia !== null)
  ) {
    return null;
  }
  return {
    id_publico: datos.id_publico,
    folio: datos.folio,
    estado,
    oferta,
    ofrecido_en: esObjeto(datos.asignacion) && typeof datos.asignacion.ofrecido_en === 'string' ? datos.asignacion.ofrecido_en : null,
    por_responder: datos.por_responder,
    siguiente,
    ventana,
    recogida,
    entrega,
    entrega_en_la_recogida: datos.entrega_en_la_recogida,
    puntos: { recogida: leerPunto(datos.recogida), entrega: leerPunto(datos.entrega) },
    cliente,
    lavanderia,
    evidencias: evidencias as PedidoDelRepartidor['evidencias'],
  };
}

function leerEstado(datos: unknown): EstadoOperativo | null {
  if (!esObjeto(datos) || typeof datos.codigo !== 'string' || typeof datos.nombre !== 'string') {
    return null;
  }
  return { codigo: datos.codigo, nombre: datos.nombre };
}

// El estado de su oferta, o undefined si no es del contrato (null ya se leyó antes: sin oferta).
function leerOferta(datos: unknown): string | undefined {
  return esObjeto(datos) && typeof datos.estado === 'string' ? datos.estado : undefined;
}

// El paso siguiente, o undefined si no es del contrato (null ya se leyó antes: no hay botón). Sin "fotos", el paso
// no las pide.
function leerPaso(datos: unknown): PasoSiguiente | undefined {
  if (!esObjeto(datos) || typeof datos.estado !== 'string' || typeof datos.boton !== 'string') {
    return undefined;
  }
  const fotos = leerFotosDelPaso(datos.fotos);
  if (fotos === undefined) {
    return undefined;
  }
  return { estado: datos.estado, boton: datos.boton, fotos };
}

// Texto, o null si viene vacío; cualquier otra cosa no es del contrato (undefined).
function textoOVacio(valor: unknown): string | null | undefined {
  if (valor === null || valor === undefined) {
    return null;
  }
  return typeof valor === 'string' ? valor : undefined;
}

function leerLavanderia(datos: unknown): LavanderiaDelPedido | null {
  if (!esObjeto(datos) || typeof datos.id_publico !== 'string' || typeof datos.nombre !== 'string') {
    return null;
  }
  const partes = (['calle', 'numero', 'colonia', 'codigo_postal'] as const).map((parte) => textoOVacio(datos[parte]));
  if (partes.some((parte) => parte === undefined)) {
    return null;
  }
  const [calle, numero, colonia, codigoPostal] = partes as (string | null)[];
  return { id_publico: datos.id_publico, nombre: datos.nombre, calle, numero, colonia, codigo_postal: codigoPostal };
}

function leerEvidencia(datos: unknown): { tipo: string; tomada_en: string } | null {
  if (!esObjeto(datos) || typeof datos.tipo !== 'string' || typeof datos.tomada_en !== 'string') {
    return null;
  }
  return { tipo: datos.tipo, tomada_en: datos.tomada_en };
}

