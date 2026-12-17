// Los textos del perfil del usuario y del soporte (openspec/changes/perfil-y-soporte), juntos para revisarlos en un solo
// lugar. Siguen las imágenes a15-perfil y a16-soporte de la Propuesta 04 en lo que tiene escenario.
import { errorDeCampo, MENSAJES, mensajeGeneral } from '../acceso/mensajes';
import type { Falla } from '../configuracion/api';
import type { FallaDelReporte } from './api';

export const TEXTOS_DEL_PERFIL_DE_USUARIO = {
  // La entrada desde la pantalla principal y el encabezado de la pantalla.
  miPerfil: 'Mi perfil',
  cargando: 'Cargando tu perfil…',
  // La foto (perfil-usuario-E03 y E04), con los botones de la imagen a15-perfil-foto.
  tuFotoDePerfil: 'Tu foto de perfil',
  tomarFoto: 'Tomar foto',
  elegirDeLaGaleria: 'Elegir de la galería',
  fotoGuardada: 'Guardamos tu foto.',
  // Sin escenario propio: sin permiso de la cámara, la galería sigue sirviendo, porque no pide permiso.
  sinPermisoDeLaCamara: 'Sin permiso de la cámara no podemos tomar la foto. Puedes elegirla de tu galería.',
  // Sin escenario propio: la foto que no se pudo leer o comprimir en el teléfono no se sube.
  fotoNoPreparada: 'No pudimos preparar la foto. Intenta con otra.',
  // El nombre (perfil-usuario-E01 y E02).
  nombre: 'Nombre',
  guardarNombre: 'Guardar nombre',
  nombreGuardado: 'Guardamos tu nombre.',
  // El correo solo se ve: no se cambia desde el perfil (proposal.md, "Qué NO cambia").
  correo: 'Correo',
  ayudaDelCorreo: 'Es el correo con el que entras.',
  // Las direcciones guardadas son las favoritas de la cuenta y las usadas antes (perfil-usuario-E05; C-297).
  direccionesGuardadas: 'Direcciones guardadas',
  cargandoDirecciones: 'Cargando tus direcciones…',
  sinDirecciones: 'Todavía no tienes direcciones guardadas.',
  // Las notificaciones (perfil-usuario-E08): si los avisos están activos y, si no, cómo activarlos. Del mock no entran
  // los interruptores por tipo de aviso, que no tienen cita (proposal.md, "Fuera del contrato").
  notificaciones: 'Notificaciones',
  avisosActivos: 'Los avisos de tus pedidos están activos.',
  avisosApagados: 'Los avisos de tus pedidos están apagados.',
  activarAvisos: 'Activar avisos',
  // Ya negó la petición, o los apagó: solo se activan en los ajustes del sistema.
  activalosEnLosAjustes: 'Puedes activarlos en los ajustes del teléfono.',
  abrirAjustes: 'Abrir ajustes',
  // Soporte (perfil-usuario-E09 y E10), con la imagen a16-soporte.
  ayuda: 'Ayuda',
  tituloDeWhatsApp: 'Escríbenos por WhatsApp',
  textoDeWhatsApp: 'Te atendemos por WhatsApp Business.',
  buscandoElNumero: 'Buscando el número de soporte…',
  abrirWhatsApp: 'Abrir WhatsApp',
  // Sin número configurado (DD-082): la opción aparece como no disponible.
  whatsAppNoDisponible: 'WhatsApp no disponible',
  sinNumero: 'Por ahora no tenemos un número de WhatsApp de soporte.',
  // Sin escenario propio: el teléfono no pudo abrir el enlace.
  noSeAbrioWhatsApp: 'No se pudo abrir WhatsApp. Intenta de nuevo.',
  // El reporte (perfil-usuario-E11 y E12). Del mock no entra "¿Sobre qué es?": clasificar el reporte por tema no tiene
  // cita (proposal.md, "Fuera del contrato").
  tituloDelReporte: 'Reportar un problema',
  sobreTuPedido: 'Sobre tu pedido',
  descripcion: 'Cuéntanos qué pasó',
  enviarReporte: 'Enviar reporte',
  // La confirmación no promete un tiempo de respuesta (perfil-usuario-E11): a quién le llega es DD-108.
  reporteRecibido: 'Recibimos tu reporte. Gracias por avisarnos.',
  // Los métodos de pago (perfil-usuario-E07, E18 y E19; C-198; DD-055, lectura provisional): las tarjetas guardadas en
  // la pasarela, quitar una con confirmación y agregar otra en la página de la pasarela. OXXO no se guarda.
  metodosDePago: 'Métodos de pago',
  cargandoTarjetas: 'Cargando tus tarjetas…',
  sinTarjetas: 'Todavía no tienes tarjetas guardadas. Puedes guardar una al pagar tu pedido o agregarla aquí.',
  dondeSeGuardan: 'Tus tarjetas las guarda la pasarela de pago: nosotros nunca vemos su número.',
  oxxoNoSeGuarda: 'El pago en efectivo en OXXO no se guarda: cada pedido te da su propia referencia para pagar en la tienda.',
  agregarTarjeta: 'Agregar tarjeta',
  quitar: 'Quitar',
  confirmarQuitar: '¿Quitar esta tarjeta?',
  tarjetaQuitada: 'Quitamos tu tarjeta.',
  // Sin escenario propio: la vista de la pasarela no se abrió.
  noSeAbrioLaPasarela: 'No se pudo abrir la página de pago. Intenta de nuevo.',
  // Borrar la cuenta (perfil-usuario-E15), con la confirmación de la imagen a15-perfil-eliminar.
  eliminarMiCuenta: 'Eliminar mi cuenta',
  confirmarEliminar: '¿Eliminar tu cuenta?',
  noSePuedeDeshacer: 'No se puede deshacer.',
  cancelar: 'Cancelar',
  eliminar: 'Eliminar',
} as const;

/** El nombre de cada marca como lo dice la gente; una que no está aquí, con su primera letra en mayúscula. */
const MARCAS: Record<string, string> = {
  visa: 'Visa',
  mastercard: 'Mastercard',
  amex: 'American Express',
  discover: 'Discover',
  diners: 'Diners Club',
  jcb: 'JCB',
  unionpay: 'UnionPay',
};

/** "Visa terminación 4242". */
export function nombreDeLaTarjeta({ marca, ultimos_4 }: { marca: string; ultimos_4: string }): string {
  const nombre = MARCAS[marca] ?? (marca === '' ? 'Tarjeta' : marca.charAt(0).toUpperCase() + marca.slice(1));
  return `${nombre} terminación ${ultimos_4}`;
}

/** "Vence 03/29": el mes con dos cifras y el año con las dos últimas. */
export function vencimientoDeLaTarjeta({ vence_mes, vence_anio }: { vence_mes: number; vence_anio: number }): string {
  return `Vence ${String(vence_mes).padStart(2, '0')}/${String(vence_anio % 100).padStart(2, '0')}`;
}

/** El texto de la confirmación para quitar una tarjeta. */
export function textoDeQuitar(tarjeta: { marca: string; ultimos_4: string }): string {
  return `${nombreDeLaTarjeta(tarjeta)}. Para volver a usarla tendrás que escribirla de nuevo al pagar.`;
}

/** "Sobre tu pedido DGO-000123", o sin folio si la ruta no lo trae. */
export function sobreElPedido(folio: string | null): string {
  return folio ? `${TEXTOS_DEL_PERFIL_DE_USUARIO.sobreTuPedido} ${folio}` : TEXTOS_DEL_PERFIL_DE_USUARIO.sobreTuPedido;
}

/**
 * El mensaje general de un nombre que no se guardó. El error del nombre (422) va junto al campo (perfil-usuario-E02);
 * aquí, solo si es de otro campo. Sin conexión o con el servidor caído, sin escenario propio: los mensajes generales de
 * la app.
 */
export function mensajeDelNombre(falla: Falla): string | undefined {
  if (falla.motivo === 'invalido') {
    return mensajeGeneral(falla, ['nombre']);
  }
  return falla.motivo === 'sin-conexion' ? MENSAJES.sinConexion : MENSAJES.servidor;
}

/**
 * Por qué no se guardó la foto, junto a ella. Si la API la rechaza (perfil-usuario-E04), su error en "foto": que no es
 * una imagen de los tipos que acepta o que pasa el peso máximo. Sin conexión o con el servidor caído, sin escenario
 * propio: los mensajes generales de la app.
 */
export function mensajeDeLaFoto(falla: Falla): string {
  switch (falla.motivo) {
    case 'invalido':
      return errorDeCampo(falla, 'foto') ?? mensajeGeneral(falla, ['foto']) ?? MENSAJES.servidor;
    case 'sin-conexion':
      return MENSAJES.sinConexion;
    default:
      return MENSAJES.servidor;
  }
}

/**
 * El mensaje general de un reporte que no se guardó. El error de la descripción (422) va junto al campo
 * (perfil-usuario-E12). Un pedido que no es de la cuenta (404), sin conexión o con el servidor caído, sin escenario
 * propio en la app: los mensajes generales.
 */
export function mensajeDelReporte(falla: FallaDelReporte): string | undefined {
  switch (falla.motivo) {
    case 'invalido':
      return mensajeGeneral(falla, ['descripcion']);
    case 'sin-conexion':
      return MENSAJES.sinConexion;
    default:
      return MENSAJES.servidor;
  }
}
