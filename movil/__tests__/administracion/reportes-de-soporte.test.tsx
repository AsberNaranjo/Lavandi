// Spec: openspec/changes/administracion-en-la-app/specs/administracion-en-la-app/spec.md, requisito "Los reportes de
// soporte en la app": administracion-app-E90 (la lista con el filtro por estado), administracion-app-E91 (la ficha) y
// administracion-app-E92 (marcar como atendido), con administracion-app-E03 (la entrada desde el inicio del módulo).
// Tarea 8.5 de tasks.md.
//
// El Módulo A #16 pide el "formulario de reporte" (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3), y nadie veía los
// reportes guardados (hallazgo M13 de la auditoría del 2026-12-07). Es la lectura provisional de DD-108, que sigue
// abierta: el reporte le llega a la administración; cómo se le responde a la persona, por confirmar. La app muestra lo
// que responde la API, con el contrato del comentario de
// servidor/app/Http/Controllers/Api/Administracion/ReportesDeSoporteController.php.
//
// Se abre la app real, con las rutas de movil/app/ (ADR-0017), en iPhone y en Android, con el servidor simulado de la
// administración (__tests__/apoyo/administracion.ts) y los reportes de __tests__/apoyo/administracion/reportes-de-soporte.ts.
import { act, fireEvent, screen, waitFor, within } from 'expo-router/testing-library';

import {
  abrirLaAppConLaAdministracion,
  PLATAFORMAS,
  RUTA_DEL_INICIO,
  usarElServidorDeLaAdministracion,
  type Plataforma,
} from '../apoyo/administracion';
import {
  agregarLosReportes,
  ATENDIDO,
  DE_ANA,
  MENSAJE_DE_NO_EXISTE,
  SIN_PLAZA,
} from '../apoyo/administracion/reportes-de-soporte';
import { DialogoDeLaApp, type BotonDelDialogo } from '../../src/piezas/dialogoDeLaApp';

// La primera pantalla tarda más mientras Jest prepara el entorno.
jest.setTimeout(60_000);

const servidor = usarElServidorDeLaAdministracion('administracion-reportes-de-soporte');

const RUTA_DE_LOS_REPORTES = '/administracion/reportes-de-soporte';

let dialogo: jest.SpyInstance;

beforeEach(() => {
  dialogo = jest.spyOn(DialogoDeLaApp, 'alert').mockImplementation(() => {});
  dialogo.mockClear();
});

/** Las peticiones a los reportes: "GET /administracion/reportes-de-soporte?estado=recibido". */
function peticionesDeReportes(): string[] {
  return servidor()
    .peticiones()
    .filter(({ ruta }) => ruta.startsWith(RUTA_DE_LOS_REPORTES))
    .map(({ metodo, ruta }) => `${metodo} ${ruta}`);
}

async function abrirLaLista(plataforma: Plataforma) {
  await abrirLaAppConLaAdministracion(plataforma, RUTA_DE_LOS_REPORTES);
  await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LOS_REPORTES));
  expect(await screen.findByRole('header', { name: 'Reportes de soporte' })).toBeOnTheScreen();
}

async function abrirLaFicha(plataforma: Plataforma, idPublico: string) {
  await abrirLaAppConLaAdministracion(plataforma, `${RUTA_DE_LOS_REPORTES}/${idPublico}`);
  expect(await screen.findByRole('header', { name: 'Reporte de soporte' })).toBeOnTheScreen();
}

/** Los reportes de la lista, por su id_publico, en su orden. */
function reportesDeLaLista(): string[] {
  return screen.getAllByTestId(/^reporte-/).map((fila) => String(fila.props.testID).replace(/^reporte-/, ''));
}

describe('administracion-app-E90: la lista de reportes de soporte, con su filtro por estado', () => {
  test.each(PLATAFORMAS)(
    'administracion-app-E90 — (%s) se abre desde el inicio del módulo; al abrir trae los sin atender, y el filtro cambia a los atendidos o a todos',
    async (plataforma) => {
      agregarLosReportes(servidor());
      await abrirLaAppConLaAdministracion(plataforma, RUTA_DEL_INICIO);
      await fireEvent.press(await screen.findByRole('link', { name: 'Reportes de soporte' }));
      await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LOS_REPORTES));

      // Sin atender, del más reciente al más antiguo.
      await waitFor(() => expect(reportesDeLaLista()).toEqual([SIN_PLAZA.id_publico, DE_ANA.id_publico]));
      expect(peticionesDeReportes()).toContain(`GET ${RUTA_DE_LOS_REPORTES}?estado=recibido`);
      const fila = within(screen.getByTestId(`reporte-${DE_ANA.id_publico}`));
      expect(fila.getByText('Sin atender')).toBeOnTheScreen();
      expect(fila.getByText('ana@ejemplo.com')).toBeOnTheScreen();
      expect(fila.getByText(DE_ANA.descripcion)).toBeOnTheScreen();

      await fireEvent.press(screen.getByRole('tab', { name: 'Atendidos' }));
      await waitFor(() => expect(reportesDeLaLista()).toEqual([ATENDIDO.id_publico]));
      expect(peticionesDeReportes()).toContain(`GET ${RUTA_DE_LOS_REPORTES}?estado=atendido`);

      await fireEvent.press(screen.getByRole('tab', { name: 'Todos' }));
      await waitFor(() =>
        expect(reportesDeLaLista()).toEqual([SIN_PLAZA.id_publico, DE_ANA.id_publico, ATENDIDO.id_publico]),
      );
      expect(peticionesDeReportes()).toContain(`GET ${RUTA_DE_LOS_REPORTES}`);
    },
  );

  test.each(PLATAFORMAS)(
    'administracion-app-E90 — (%s) sin reportes sin atender, lo dice; tocar un reporte abre su ficha',
    async (plataforma) => {
      agregarLosReportes(servidor(), [ATENDIDO]);
      await abrirLaLista(plataforma);

      expect(await screen.findByText('No hay reportes sin atender.')).toBeOnTheScreen();

      await fireEvent.press(screen.getByRole('tab', { name: 'Todos' }));
      await fireEvent.press(await screen.findByTestId(`reporte-${ATENDIDO.id_publico}`));
      await waitFor(() => expect(screen).toHavePathname(`${RUTA_DE_LOS_REPORTES}/${ATENDIDO.id_publico}`));
      expect(await screen.findByText(ATENDIDO.descripcion)).toBeOnTheScreen();
    },
  );
});

describe('administracion-app-E91: la ficha del reporte', () => {
  test.each(PLATAFORMAS)(
    'administracion-app-E91 — (%s) trae lo que escribió, quién lo mandó con su correo y su teléfono, el pedido y la plaza, y marca por confirmar cómo se le responde (DD-108)',
    async (plataforma) => {
      agregarLosReportes(servidor());
      await abrirLaFicha(plataforma, DE_ANA.id_publico);

      expect(await screen.findByText(DE_ANA.descripcion)).toBeOnTheScreen();
      expect(screen.getByTestId('dato-correo').props.accessibilityLabel).toBe('Correo: ana@ejemplo.com');
      expect(screen.getByTestId('dato-telefono').props.accessibilityLabel).toBe('Teléfono: 6180000101');
      expect(screen.getByTestId('dato-pedido').props.accessibilityLabel).toBe('Pedido: 7K2M9QXA');
      expect(screen.getByTestId('dato-plaza').props.accessibilityLabel).toBe('Plaza: Plaza de prueba Durango');
      expect(screen.getByTestId('espera-como-se-le-responde').props.accessibilityLabel).toBe(
        'Cómo se le responde a la persona: Todavía no está definido',
      );
      expect(screen.getByRole('button', { name: 'Marcar como atendido' })).toBeOnTheScreen();
    },
  );

  test.each(PLATAFORMAS)(
    'administracion-app-E91 — (%s) sin pedido ni plaza lo dice; uno atendido no ofrece atenderlo; uno que no existe lo dice sin ningún dato',
    async (plataforma) => {
      agregarLosReportes(servidor());
      await abrirLaFicha(plataforma, SIN_PLAZA.id_publico);
      expect(await screen.findByText(SIN_PLAZA.descripcion)).toBeOnTheScreen();
      expect(screen.getByTestId('dato-pedido').props.accessibilityLabel).toBe('Pedido: Sin pedido');
      expect(screen.getByTestId('dato-plaza').props.accessibilityLabel).toBe('Plaza: Sin plaza');
      expect(screen.getByTestId('dato-nombre').props.accessibilityLabel).toBe('Nombre: Sin nombre');

      await abrirLaFicha(plataforma, ATENDIDO.id_publico);
      expect(await screen.findByText(ATENDIDO.descripcion)).toBeOnTheScreen();
      expect(screen.getByTestId('estado-del-reporte')).toHaveTextContent('Atendido');
      expect(screen.queryByRole('button', { name: 'Marcar como atendido' })).not.toBeOnTheScreen();

      await abrirLaFicha(plataforma, '01jd8x6m3v2c9q4w5e7r8t0zzz');
      expect(await screen.findByText(MENSAJE_DE_NO_EXISTE)).toBeOnTheScreen();
      expect(screen.queryByTestId('dato-correo')).not.toBeOnTheScreen();
    },
  );
});

describe('administracion-app-E92: marcar como atendido', () => {
  test.each(PLATAFORMAS)(
    'administracion-app-E92 — (%s) "Marcar como atendido" pide su confirmación; con "Cancelar" no pasa nada; al confirmarla pide POST …/atencion y la ficha queda atendida',
    async (plataforma) => {
      const reportes = agregarLosReportes(servidor());
      await abrirLaFicha(plataforma, DE_ANA.id_publico);
      await screen.findByText(DE_ANA.descripcion);

      await fireEvent.press(screen.getByRole('button', { name: 'Marcar como atendido' }));
      const [titulo, texto, botones] = dialogo.mock.calls[dialogo.mock.calls.length - 1] as [
        string,
        string | undefined,
        BotonDelDialogo[],
      ];
      expect(titulo).toBe('Marcar como atendido');
      expect(texto).toBe(
        'El reporte queda atendido con la fecha y hora de ahora. No se puede desmarcar, y a la persona no le llega ningún aviso.',
      );

      await act(async () => {
        botones.find((boton) => boton.text === 'Cancelar')?.onPress?.();
      });
      expect(peticionesDeReportes()).not.toContain(`POST ${RUTA_DE_LOS_REPORTES}/${DE_ANA.id_publico}/atencion`);

      await fireEvent.press(screen.getByRole('button', { name: 'Marcar como atendido' }));
      const [, , otraVez] = dialogo.mock.calls[dialogo.mock.calls.length - 1] as [string, string, BotonDelDialogo[]];
      await act(async () => {
        otraVez.find((boton) => boton.text === 'Marcar como atendido')?.onPress?.();
      });

      await waitFor(() => expect(screen.getByTestId('estado-del-reporte')).toHaveTextContent('Atendido'));
      expect(peticionesDeReportes()).toContain(`POST ${RUTA_DE_LOS_REPORTES}/${DE_ANA.id_publico}/atencion`);
      expect(screen.queryByRole('button', { name: 'Marcar como atendido' })).not.toBeOnTheScreen();
      expect(reportes.reporte(DE_ANA.id_publico)?.estado).toBe('atendido');
    },
  );
});
