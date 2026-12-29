// Spec: openspec/changes/repartidor/specs/repartidor/spec.md, repartidor-E26, E29, E46 y E48 (tareas 3.9 y 3.10). El
// monto de cada entrega en el historial y el ingreso total acumulado en las estadísticas (NSV-2026-001-v8.pdf:18:ANEXO
// A, Sección A.3, Módulo C #4 y #5), como los da el servidor: la tarifa por entrega de su plaza que regía cuando aceptó
// cada pedido. Es la implementación provisional de C-318 (decisión 5 del acta del 2026-12-19), el mecanismo B de
// vault/negocio/propuesta-pago-al-repartidor.md; DD-019 sigue abierta. La app informa: no calcula liquidaciones ni
// dispersa pagos, que el contrato excluye del Módulo C.
//
// Sin monto, la entrega se ve como hasta hoy. Un servidor que todavía no manda los campos nuevos tampoco rompe nada: la
// app muestra lo de antes. Se abre la app real con la sesión de una cuenta de repartidor activo, en iPhone y en Android,
// con el servidor simulado (__tests__/apoyo/repartidor.ts).
import { fireEvent, screen, waitFor, within } from 'expo-router/testing-library';

import { MENSAJES } from '../../src/acceso/mensajes';
import {
  abrirLaAppConSesion,
  PLATAFORMAS,
  PRIMERO,
  RUTA_DE_LAS_ESTADISTICAS,
  RUTA_DE_LOS_PEDIDOS,
  RUTA_DEL_HISTORIAL,
  SEGUNDO,
  usarElServidorDelRepartidor,
  type Plataforma,
} from '../apoyo/repartidor';

// La primera pantalla tarda más mientras Jest prepara el entorno.
jest.setTimeout(60_000);

const servidor = usarElServidorDelRepartidor('modulo-c-montos');

const INFORMATIVO = 'Es informativo. El pago se hace fuera de la app.';
const CON_TU_LAVANDERIA = 'Tu pago lo acuerdas con tu lavandería.';

/** Dos entregas: la del 4 de diciembre, aceptada con la tarifa de $35.00, y la del 3, de antes de que hubiera tarifa. */
const ENTREGAS = [
  {
    id_publico: SEGUNDO.id_publico,
    folio: SEGUNDO.folio,
    entregado_en: '2026-12-04T23:10:00Z',
    fecha: '2026-12-04',
    monto_de_la_entrega: '35.00',
  },
  {
    id_publico: PRIMERO.id_publico,
    folio: PRIMERO.folio,
    entregado_en: '2026-12-04T01:30:00Z',
    fecha: '2026-12-03',
    monto_de_la_entrega: null,
  },
];

async function abrirElHistorial(plataforma: Plataforma) {
  await abrirLaAppConSesion(plataforma, RUTA_DE_LOS_PEDIDOS);
  await fireEvent.press(await screen.findByRole('link', { name: 'Historial de entregas' }));
  await waitFor(() => expect(screen).toHavePathname(RUTA_DEL_HISTORIAL));
  await screen.findByRole('header', { name: 'Historial de entregas' });
}

async function abrirLasEstadisticas(plataforma: Plataforma) {
  await abrirLaAppConSesion(plataforma, RUTA_DE_LOS_PEDIDOS);
  await fireEvent.press(await screen.findByRole('link', { name: 'Mis estadísticas' }));
  await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LAS_ESTADISTICAS));
  await screen.findByRole('header', { name: 'Mis estadísticas' });
}

describe('repartidor-E26: el monto de cada entrega', () => {
  test.each(PLATAFORMAS)(
    'repartidor-E26 — (%s) la entrega con monto dice "Monto de la entrega: $35.00"',
    async (plataforma) => {
      servidor().historial = ENTREGAS;

      await abrirElHistorial(plataforma);

      const segundo = within(await screen.findByTestId(`entregado-${SEGUNDO.id_publico}`));
      expect(segundo.getByTestId('monto-de-la-entrega')).toHaveTextContent('Monto de la entrega: $35.00');
      // La cifra se muestra tal como la da el servidor, con su separador de miles.
      expect(segundo.getByText('Pedido 3HT8W2QZ')).toBeOnTheScreen();
      expect(segundo.getByText('Entregado el viernes 4 de diciembre')).toBeOnTheScreen();
    },
  );

  test('repartidor-E26 — la entrega se lee completa, con su monto, en un solo anuncio', async () => {
    servidor().historial = [{ ...ENTREGAS[0], calificacion: { estrellas: 5, comentario: 'Muy amable.' } }];

    await abrirElHistorial('ios');

    expect(
      await screen.findByLabelText(
        'Pedido 3HT8W2QZ, entregado el viernes 4 de diciembre. Monto de la entrega: $35.00. Calificación: 5 de 5. Muy amable.',
      ),
    ).toBeOnTheScreen();
  });

  test('repartidor-E26 — un monto de miles se escribe con su separador', async () => {
    servidor().historial = [{ ...ENTREGAS[0], monto_de_la_entrega: '1250.00' }];

    await abrirElHistorial('android');

    expect(await screen.findByText('Monto de la entrega: $1,250.00')).toBeOnTheScreen();
  });

  // Sin escenario propio: una respuesta fuera del contrato no se pinta a medias, como en el resto de la app.
  test.each([['35'], [35], ['treinta y cinco']])(
    'repartidor-E26 — un monto fuera del contrato (%p) cuenta como falla del servidor',
    async (monto) => {
      servidor().historial = [{ ...ENTREGAS[0], monto_de_la_entrega: monto }];

      await abrirElHistorial('ios');

      expect(await screen.findByText(MENSAJES.servidor)).toBeOnTheScreen();
      expect(screen.queryByText('Pedido 3HT8W2QZ')).not.toBeOnTheScreen();
    },
  );
});

describe('repartidor-E29: el ingreso total acumulado', () => {
  test.each(PLATAFORMAS)(
    'repartidor-E29 — (%s) ve $70.00 y, debajo, "No incluye 1 entrega sin monto."',
    async (plataforma) => {
      servidor().estadisticas = {
        entregas_del_dia: 1,
        entregas_de_la_semana: 3,
        ingreso_acumulado: '70.00',
        entregas_sin_monto: 1,
      };

      await abrirLasEstadisticas(plataforma);

      const ingreso = within(await screen.findByTestId('ingreso-acumulado'));
      expect(ingreso.getByText('Ingreso total acumulado')).toBeOnTheScreen();
      expect(ingreso.getByText('$70.00')).toBeOnTheScreen();
      expect(screen.getByLabelText('Ingreso total acumulado: $70.00')).toBeOnTheScreen();
      expect(screen.getByText('No incluye 1 entrega sin monto.')).toBeOnTheScreen();
      // Las del día y de la semana siguen como estaban (repartidor-E28).
      expect(within(screen.getByTestId('entregas-del-dia')).getByText('1')).toBeOnTheScreen();
      expect(within(screen.getByTestId('entregas-de-la-semana')).getByText('3')).toBeOnTheScreen();
    },
  );

  test('repartidor-E29 — con todas sus entregas con monto, no dice nada de las que no lo tienen', async () => {
    servidor().estadisticas = {
      entregas_del_dia: 0,
      entregas_de_la_semana: 2,
      ingreso_acumulado: '1250.50',
      entregas_sin_monto: 0,
    };

    await abrirLasEstadisticas('android');

    expect(await screen.findByLabelText('Ingreso total acumulado: $1,250.50')).toBeOnTheScreen();
    expect(screen.queryByText(/sin monto/)).not.toBeOnTheScreen();
  });

  // Sin escenario propio: una respuesta fuera del contrato no se pinta a medias.
  test.each([
    [{ ingreso_acumulado: 70 }],
    [{ ingreso_acumulado: '70' }],
    [{ entregas_sin_monto: -1 }],
    [{ entregas_sin_monto: '1' }],
  ])('repartidor-E29 — una cifra fuera del contrato (%p) cuenta como falla del servidor', async (cifras) => {
    servidor().estadisticas = { entregas_del_dia: 1, entregas_de_la_semana: 3, ...cifras };

    await abrirLasEstadisticas('ios');

    expect(await screen.findByText(MENSAJES.servidor)).toBeOnTheScreen();
    expect(screen.queryByTestId('tarjeta-de-cifras')).not.toBeOnTheScreen();
  });
});

describe('repartidor-E46: una plaza sin tarifa no inventa una cifra', () => {
  test.each(PLATAFORMAS)('repartidor-E46 — (%s) la entrega sin monto no muestra ninguna cifra', async (plataforma) => {
    servidor().historial = ENTREGAS;

    await abrirElHistorial(plataforma);

    const primero = within(await screen.findByTestId(`entregado-${PRIMERO.id_publico}`));
    expect(primero.getByText('Pedido 7KQ2M9XA')).toBeOnTheScreen();
    expect(primero.queryByTestId('monto-de-la-entrega')).not.toBeOnTheScreen();
    expect(primero.queryByText(/\$/)).not.toBeOnTheScreen();
    expect(
      screen.getByLabelText('Pedido 7KQ2M9XA, entregado el jueves 3 de diciembre. Sin calificar.'),
    ).toBeOnTheScreen();
  });

  test('repartidor-E46 — las estadísticas dicen cuántas quedaron sin monto, en plural', async () => {
    servidor().estadisticas = {
      entregas_del_dia: 0,
      entregas_de_la_semana: 2,
      ingreso_acumulado: '0.00',
      entregas_sin_monto: 2,
    };

    await abrirLasEstadisticas('android');

    expect(await screen.findByLabelText('Ingreso total acumulado: $0.00')).toBeOnTheScreen();
    expect(screen.getByText('No incluye 2 entregas sin monto.')).toBeOnTheScreen();
  });

  // Sin escenario propio: un servidor que todavía no manda los campos nuevos. La app muestra lo de antes.
  test('repartidor-E46 — sin los campos nuevos, el historial se ve como antes', async () => {
    servidor().historial = ENTREGAS.map((entrega) => ({ ...entrega, monto_de_la_entrega: undefined }));
    servidor().deUnaLavanderia = undefined;

    await abrirElHistorial('ios');

    expect(await screen.findByTestId(`entregado-${SEGUNDO.id_publico}`)).toBeOnTheScreen();
    expect(screen.queryByTestId('monto-de-la-entrega')).not.toBeOnTheScreen();
    expect(screen.queryByText(CON_TU_LAVANDERIA)).not.toBeOnTheScreen();
  });

  test('repartidor-E46 — sin los campos nuevos, las estadísticas se ven como antes', async () => {
    servidor().estadisticas = {
      entregas_del_dia: 2,
      entregas_de_la_semana: 5,
      ingreso_acumulado: undefined,
      entregas_sin_monto: undefined,
    };
    servidor().deUnaLavanderia = undefined;

    await abrirLasEstadisticas('android');

    expect(await screen.findByTestId('entregas-del-dia')).toBeOnTheScreen();
    expect(screen.queryByTestId('ingreso-acumulado')).not.toBeOnTheScreen();
    expect(screen.queryByText(/sin monto/)).not.toBeOnTheScreen();
    expect(screen.queryByText(CON_TU_LAVANDERIA)).not.toBeOnTheScreen();
  });
});

describe('repartidor-E48: el monto es informativo', () => {
  test.each(PLATAFORMAS)(
    'repartidor-E48 — (%s) en su historial y en sus estadísticas ve que es informativo; sin lavandería, nada más',
    async (plataforma) => {
      servidor().historial = ENTREGAS;
      servidor().estadisticas = {
        entregas_del_dia: 1,
        entregas_de_la_semana: 3,
        ingreso_acumulado: '70.00',
        entregas_sin_monto: 1,
      };

      await abrirElHistorial(plataforma);
      expect(await screen.findByText(INFORMATIVO)).toBeOnTheScreen();
      expect(screen.queryByText(CON_TU_LAVANDERIA)).not.toBeOnTheScreen();

      await fireEvent.press(screen.getByRole('button', { name: 'Atrás' }));
      await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LOS_PEDIDOS));
      await fireEvent.press(await screen.findByRole('link', { name: 'Mis estadísticas' }));
      await screen.findByRole('header', { name: 'Mis estadísticas' });
      expect(await screen.findByText(INFORMATIVO)).toBeOnTheScreen();
      expect(screen.queryByText(CON_TU_LAVANDERIA)).not.toBeOnTheScreen();
    },
  );

  test.each(PLATAFORMAS)(
    'repartidor-E48 — (%s) el repartidor de una lavandería ve además "Tu pago lo acuerdas con tu lavandería."',
    async (plataforma) => {
      servidor().deUnaLavanderia = true;
      servidor().historial = ENTREGAS;

      await abrirElHistorial(plataforma);
      expect(await screen.findByText(INFORMATIVO)).toBeOnTheScreen();
      expect(screen.getByText(CON_TU_LAVANDERIA)).toBeOnTheScreen();

      await fireEvent.press(screen.getByRole('button', { name: 'Atrás' }));
      await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LOS_PEDIDOS));
      await fireEvent.press(await screen.findByRole('link', { name: 'Mis estadísticas' }));
      await screen.findByRole('header', { name: 'Mis estadísticas' });
      expect(await screen.findByText(INFORMATIVO)).toBeOnTheScreen();
      expect(screen.getByText(CON_TU_LAVANDERIA)).toBeOnTheScreen();
    },
  );

  test('repartidor-E48 — con el historial vacío también lo dice', async () => {
    await abrirElHistorial('android');

    expect(await screen.findByText('Todavía no tienes entregas completadas.')).toBeOnTheScreen();
    expect(screen.getByText(INFORMATIVO)).toBeOnTheScreen();
  });

  // Sin escenario propio: un valor que no es sí o no cuenta como falla del servidor.
  test('repartidor-E48 — un "de una lavandería" fuera del contrato cuenta como falla del servidor', async () => {
    servidor().deUnaLavanderia = 'sí';

    await abrirElHistorial('ios');

    expect(await screen.findByText(MENSAJES.servidor)).toBeOnTheScreen();
  });
});
