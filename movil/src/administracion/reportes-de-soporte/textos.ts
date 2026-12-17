// Los textos de los reportes de Soporte en la administración (hallazgo M13; administracion-app-E90 a E92), juntos para
// revisarlos en un solo lugar. Son los del recurso del panel de respaldo, para que la app y el panel digan lo mismo
// (servidor/app/Filament/Resources/ReportesSoporte/). Ninguno trae el nombre del producto ni el dominio (CLAUDE.md §5).
import { MENSAJES, mensajeGeneral } from '../../acceso/mensajes';
import type { FallaDeLaAdministracion } from '../api';
import { TEXTOS_DE_LA_ADMINISTRACION } from '../textos';
import type { EstadoDelReporte, ReporteDeSoporte } from './api';

/** El filtro de la lista: todos, o los de un estado. */
export type FiltroDeReportes = 'todos' | EstadoDelReporte;
export const FILTROS_DE_REPORTES: readonly FiltroDeReportes[] = ['recibido', 'atendido', 'todos'];

export const TEXTOS_DE_LOS_REPORTES = {
  /** El encabezado de la lista: el nombre de la sección en el inicio del módulo. */
  titulo: TEXTOS_DE_LA_ADMINISTRACION.secciones.reportes,
  tituloDeLaFicha: 'Reporte de soporte',
  cargandoLaLista: 'Cargando los reportes…',
  cargandoLaFicha: 'Cargando el reporte…',
  sinReportes: 'Todavía no llega ningún reporte de soporte.',
  sinReportesDelEstado: {
    recibido: 'No hay reportes sin atender.',
    atendido: 'Todavía no se atiende ningún reporte.',
  } satisfies Record<EstadoDelReporte, string>,
  intentarDeNuevo: 'Intentar de nuevo',
  paginaAnterior: 'Página anterior',
  siguientePagina: 'Siguiente página',
  filtros: {
    recibido: 'Sin atender',
    atendido: 'Atendidos',
    todos: 'Todos',
  } satisfies Record<FiltroDeReportes, string>,
  estados: {
    recibido: 'Sin atender',
    atendido: 'Atendido',
  } satisfies Record<EstadoDelReporte, string>,
  sinPedido: 'Sin pedido',
  sinFolio: 'Sin folio',
  sinPlaza: 'Sin plaza',
  sinNombre: 'Sin nombre',
  sinTelefono: 'Sin teléfono',
  llego: 'Llegó',
  atendido: 'Atendido',
  nombre: 'Nombre',
  correo: 'Correo',
  telefono: 'Teléfono',
  pedido: 'Pedido',
  plaza: 'Plaza',
  loQueEscribio: 'Lo que escribió',
  quienLoMando: 'Quién lo mandó',
  /** El 404 de la ficha, si el servidor no trae su mensaje. */
  noExiste: 'No existe el reporte.',
  marcarComoAtendido: 'Marcar como atendido',
  // Como el panel (MarcarReporteComoAtendido): no se desmarca y a la persona no le llega nada.
  confirmarLaAtencion: {
    titulo: 'Marcar como atendido',
    texto: 'El reporte queda atendido con la fecha y hora de ahora. No se puede desmarcar, y a la persona no le llega ningún aviso.',
  },
  /** Cómo se le responde a la persona es lo que DD-108 todavía no dice. */
  comoSeLeResponde: 'Cómo se le responde a la persona',
  esperaLaRespuesta: ['DD-108'],
} as const;

const TEXTOS = TEXTOS_DE_LOS_REPORTES;

/**
 * "24/11/2026, 10:30": un instante de la respuesta, que llega en UTC, en la hora del teléfono, con el formato del panel
 * (d/m/Y H:i), como cuandoYQuien() de los avisos masivos.
 */
export function instanteEnTexto(instante: string): string {
  const fecha = new Date(instante);
  const dia = `${dosDigitos(fecha.getDate())}/${dosDigitos(fecha.getMonth() + 1)}/${fecha.getFullYear()}`;
  return `${dia}, ${dosDigitos(fecha.getHours())}:${dosDigitos(fecha.getMinutes())}`;
}

/** El pedido del reporte en una palabra: su folio, que no tiene folio, o que no es de un pedido. */
export function pedidoEnTexto(pedido: ReporteDeSoporte['pedido']): string {
  return pedido === null ? TEXTOS.sinPedido : (pedido.folio ?? TEXTOS.sinFolio);
}

/** Lo que lee el lector de pantalla en cada fila: "Sin atender, ana@ejemplo.com, 01/12/2026, 10:00, La camisa…". */
export function reporteParaLeer(reporte: ReporteDeSoporte): string {
  return [
    TEXTOS.estados[reporte.estado],
    reporte.usuario.correo,
    instanteEnTexto(reporte.recibido_en),
    reporte.descripcion,
  ].join(', ');
}

/** "Página 2 de 3". */
export function paginaDeLaLista(actual: number, ultima: number): string {
  return `Página ${actual} de ${ultima}`;
}

/**
 * El mensaje de una consulta o una acción que no salió: el del servidor para un reporte que no existe (el 404), o el
 * general de la app. El 401 ya llevó al inicio de sesión y no tiene nada que decir aquí.
 */
export function mensajeDeLaFalla(falla: FallaDeLaAdministracion): string | undefined {
  switch (falla.motivo) {
    case 'no-existe':
      return falla.mensaje || TEXTOS.noExiste;
    case 'conflicto':
      return falla.mensaje || MENSAJES.servidor;
    case 'sin-sesion':
      return undefined;
    default:
      return mensajeGeneral(falla);
  }
}

function dosDigitos(numero: number): string {
  return String(numero).padStart(2, '0');
}
