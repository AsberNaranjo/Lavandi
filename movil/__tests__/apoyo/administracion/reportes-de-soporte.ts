// Apoyo de las pruebas de los reportes de Soporte en la administración de la app (hallazgo M13; administracion-app-E90 a
// E92). No es una prueba: Jest no lo corre como tal (testPathIgnorePatterns en package.json). Contesta las rutas de
// /administracion/reportes-de-soporte en el servidor simulado de la administración (__tests__/apoyo/administracion.ts),
// con el contrato del comentario de servidor/app/Http/Controllers/Api/Administracion/ReportesDeSoporteController.php:
//
// - GET reportes-de-soporte, con ?estado= (recibido o atendido; otro valor, todos) y ?pagina=, del más reciente al más
//   antiguo y en páginas, con el filtro que aplicó en "estado";
// - GET reportes-de-soporte/{id_publico}, la ficha;
// - POST reportes-de-soporte/{id_publico}/atencion, que lo deja atendido a la hora que diga la prueba y responde su
//   ficha; uno ya atendido se queda con su hora;
// - 404 con solo su mensaje a un reporte que no está.
//
// Los reportes son de prueba: lo que la app muestre sale de aquí, nunca de su código.
import { copia, respuesta, type Peticion, type ServidorDeLaAdministracion } from '../administracion';

export const MENSAJE_DE_NO_EXISTE = 'No existe el reporte.';

/** Cuántos reportes trae cada página, como ReportesDeSoporteController::POR_PAGINA. */
export const POR_PAGINA = 25;

export interface ReporteSimulado {
  id_publico: string;
  descripcion: string;
  estado: 'recibido' | 'atendido';
  recibido_en: string;
  atendido_en: string | null;
  usuario: { id_publico: string; correo: string; nombre: string | null; telefono: string | null };
  pedido: { id_publico: string; folio: string | null } | null;
  plaza: string | null;
}

/** El de Ana, sin atender, de su pedido, en la plaza de Durango. */
export const DE_ANA: ReporteSimulado = {
  id_publico: '01jd8x6m3v2c9q4w5e7r8trep1',
  descripcion: 'La camisa azul llegó con una mancha.',
  estado: 'recibido',
  recibido_en: '2026-11-03T16:00:00Z',
  atendido_en: null,
  usuario: { id_publico: '01jd8x6m3v2c9q4w5e7r8t0an1', correo: 'ana@ejemplo.com', nombre: 'Ana Prueba', telefono: '6180000101' },
  pedido: { id_publico: '01jd8x6m3v2c9q4w5e7r8tped1', folio: '7K2M9QXA' },
  plaza: 'Plaza de prueba Durango',
};

/** El de una cuenta sin pedidos ni direcciones: sin pedido y sin plaza (perfil-usuario-E17). */
export const SIN_PLAZA: ReporteSimulado = {
  id_publico: '01jd8x6m3v2c9q4w5e7r8trep2',
  descripcion: 'No me llega el correo para cambiar mi contraseña.',
  estado: 'recibido',
  recibido_en: '2026-11-04T15:30:00Z',
  atendido_en: null,
  usuario: { id_publico: '01jd8x6m3v2c9q4w5e7r8t0sd3', correo: 'cuenta-nueva@ejemplo.com', nombre: null, telefono: null },
  pedido: null,
  plaza: null,
};

/** Uno ya atendido. */
export const ATENDIDO: ReporteSimulado = {
  id_publico: '01jd8x6m3v2c9q4w5e7r8trep3',
  descripcion: 'Ya se resolvió, gracias.',
  estado: 'atendido',
  recibido_en: '2026-11-01T14:00:00Z',
  atendido_en: '2026-11-02T17:15:00Z',
  usuario: { id_publico: '01jd8x6m3v2c9q4w5e7r8t0be2', correo: 'beto@ejemplo.com', nombre: 'Beto Prueba', telefono: '8710000202' },
  pedido: null,
  plaza: 'Plaza de prueba Torreón',
};

export const REPORTES: readonly ReporteSimulado[] = [DE_ANA, SIN_PLAZA, ATENDIDO];

const LISTA = /^\/administracion\/reportes-de-soporte(?:\?(.*))?$/;
const FICHA = /^\/administracion\/reportes-de-soporte\/([^/?]+)$/;
const ATENCION = /^\/administracion\/reportes-de-soporte\/([^/?]+)\/atencion$/;

export class ReportesSimulados {
  readonly reportes: ReporteSimulado[];
  /** La hora a la que el servidor marca atendido un reporte, en UTC. */
  horaDeAtencion = '2026-11-04T17:00:00Z';

  constructor(reportes: readonly ReporteSimulado[]) {
    this.reportes = copia([...reportes]);
  }

  reporte(idPublico: string): ReporteSimulado | undefined {
    return this.reportes.find((reporte) => reporte.id_publico === idPublico);
  }

  readonly contestar = ({ metodo, ruta }: Peticion): unknown => {
    const lista = LISTA.exec(ruta);
    if (metodo === 'GET' && lista) {
      return respuesta(200, this.lista(new URLSearchParams(lista[1] ?? '')));
    }
    const ficha = FICHA.exec(ruta);
    if (metodo === 'GET' && ficha) {
      return this.conLaFicha(ficha[1], () => {});
    }
    const atencion = ATENCION.exec(ruta);
    if (metodo === 'POST' && atencion) {
      return this.conLaFicha(atencion[1], (reporte) => {
        if (reporte.estado === 'recibido') {
          reporte.estado = 'atendido';
          reporte.atendido_en = this.horaDeAtencion;
        }
      });
    }
    return undefined;
  };

  private lista(parametros: URLSearchParams) {
    const pedido = parametros.get('estado');
    const estado = pedido === 'recibido' || pedido === 'atendido' ? pedido : null;
    const numero = Number(parametros.get('pagina'));
    const actual = Number.isInteger(numero) && numero >= 1 ? numero : 1;
    const encontrados = this.reportes
      .filter((reporte) => estado === null || reporte.estado === estado)
      .sort((uno, otro) => otro.recibido_en.localeCompare(uno.recibido_en));
    return {
      reportes: encontrados.slice((actual - 1) * POR_PAGINA, actual * POR_PAGINA),
      pagina: {
        actual,
        ultima: Math.max(1, Math.ceil(encontrados.length / POR_PAGINA)),
        por_pagina: POR_PAGINA,
        total: encontrados.length,
      },
      estado,
    };
  }

  private conLaFicha(idPublico: string, cambiar: (reporte: ReporteSimulado) => void) {
    const reporte = this.reporte(decodeURIComponent(idPublico));
    if (!reporte) {
      return respuesta(404, { message: MENSAJE_DE_NO_EXISTE });
    }
    cambiar(reporte);
    return respuesta(200, { reporte });
  }
}

/** Pone los reportes en el servidor simulado de la administración, los de las pruebas si no se dicen otros. */
export function agregarLosReportes(
  servidor: ServidorDeLaAdministracion,
  reportes: readonly ReporteSimulado[] = REPORTES,
): ReportesSimulados {
  const simulados = new ReportesSimulados(reportes);
  servidor.agregar(simulados.contestar);
  return simulados;
}
