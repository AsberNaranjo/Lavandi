// Spec: openspec/changes/historial-y-calificacion/specs/historial/spec.md, historial-E11, historial-E14, historial-E15 e
// historial-E16 (tarea 3.4). A quién califica el usuario: al servicio y al repartidor que le entregó el pedido, cada uno
// aparte y cada uno opcional (C-200, que responde DD-052; NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #14;
// :18:Módulo C #4).
//
// "Mis pedidos" ofrece calificar lo que falta de cada pedido Entregado, y la pantalla pide solo eso: el servicio, el
// repartidor o los dos. La del servicio va a POST /api/pedidos/{id_publico}/calificacion y la del repartidor a
// POST /api/pedidos/{id_publico}/calificacion-del-repartidor, con el mismo cuerpo. El repartidor solo se ofrece si el
// servidor lo manda en el pedido ("repartidor": { "calificacion": … }), es decir, si él lo entregó (historial-E16).
//
// Se abre la app real, con las rutas de movil/app/ (ADR-0017), en iPhone y en Android, con el servidor simulado con el
// "Contrato de la API: la calificación" de openspec/changes/historial-y-calificacion/design.md.
import path from 'node:path';

import { fireEvent, renderRouter, screen, waitFor, within } from 'expo-router/testing-library';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

import { marcarBienvenidaVista } from '../../src/bienvenida/vista';
import { comprobarInstalacion } from '../../src/instalacion/marca';
import { guardarToken } from '../../src/sesion/almacen';

// La primera pantalla tarda más mientras Jest prepara el entorno.
jest.setTimeout(60_000);

const APP = path.resolve(__dirname, '..', '..', 'app');
const BASE = 'http://api.prueba.invalid/historial-quien-recibe';
const TOKEN = 'token-historial-quien-recibe';
const USUARIO = { id_publico: '01JD0000000000000000000000', correo: 'persona@ejemplo.com', rol: 'usuario' };
const PLATAFORMAS = ['ios', 'android'] as const;
type Plataforma = (typeof PLATAFORMAS)[number];

const CENTRO = { id_publico: '01jd8x6m3v2c9q4w5e7r8t0yc1', nombre: 'Lavandería de prueba centro' };
const ENTREGADO = { codigo: 'entregado', nombre: 'Entregado', visible_usuario: true };

type Calificacion = { estrellas: number; comentario: string | null };

/** Un pedido del servidor falso: con repartidor si lo entregó uno, y sus dos calificaciones, si ya las tiene. */
interface PedidoGuardado {
  id_publico: string;
  folio: string;
  fecha: string;
  conRepartidor: boolean;
  servicio: Calificacion | null;
  repartidor: Calificacion | null;
}

// Lo entregó su repartidor y no tiene ninguna calificación.
const CON_REPARTIDOR = '01jd8x6m3v2c9q4w5e7r8t0yd2';
// Lo entregó su repartidor y ya tiene la del servicio.
const SOLO_FALTA_EL_REPARTIDOR = '01jd8x6m3v2c9q4w5e7r8t0yd3';
// Entregado sin repartidor que calificar (historial-E16).
const SIN_REPARTIDOR = '01jd8x6m3v2c9q4w5e7r8t0yd4';
// Con las dos calificaciones.
const CALIFICADO = '01jd8x6m3v2c9q4w5e7r8t0yd5';

let pedidos: Map<string, PedidoGuardado>;
// Una prueba puede contestar otra cosa a una de las dos calificaciones; undefined, la del servidor falso.
let contestar: ((destino: 'calificacion' | 'calificacion-del-repartidor', cuerpo: unknown) => unknown) | null;

// La simulación de __mocks__/, la misma instancia que importa la app.
const almacen = SecureStore as unknown as { __vaciar(): void };

const direccionOriginal = process.env.EXPO_PUBLIC_API_URL;
const nombreOriginal = process.env.EXPO_PUBLIC_NOMBRE_APP;
const fetchOriginal = global.fetch;
let fetchFalso: jest.Mock;

function respuesta(status: number, cuerpo: unknown) {
  return { ok: status >= 200 && status < 300, status, json: async () => cuerpo };
}

function guardados(): PedidoGuardado[] {
  return [
    { id_publico: CON_REPARTIDOR, folio: '3HT8W2QZ', fecha: '2026-11-06', conRepartidor: true, servicio: null, repartidor: null },
    {
      id_publico: SOLO_FALTA_EL_REPARTIDOR,
      folio: '9PL4X7RB',
      fecha: '2026-10-09',
      conRepartidor: true,
      servicio: { estrellas: 4, comentario: null },
      repartidor: null,
    },
    { id_publico: SIN_REPARTIDOR, folio: '5MN3K8TD', fecha: '2026-10-02', conRepartidor: false, servicio: null, repartidor: null },
    {
      id_publico: CALIFICADO,
      folio: '2WQ7Z4LC',
      fecha: '2026-09-20',
      conRepartidor: true,
      servicio: { estrellas: 5, comentario: null },
      repartidor: { estrellas: 3, comentario: 'Llegó tarde.' },
    },
  ];
}

/** El pedido como sale en GET /api/pedidos. */
function comoSale({ id_publico, folio, fecha, conRepartidor, servicio, repartidor }: PedidoGuardado) {
  return {
    id_publico,
    folio,
    fecha,
    lavanderia: CENTRO,
    estado: ENTREGADO,
    calificacion: servicio,
    repartidor: conRepartidor ? { calificacion: repartidor } : null,
  };
}

/** Lo que hace el servidor con cada calificación: el mismo cuerpo y las mismas reglas, y los 409 de cada una. */
function calificar(id: string, destino: 'calificacion' | 'calificacion-del-repartidor', cuerpo: unknown) {
  const pedido = pedidos.get(id);
  if (!pedido) {
    return respuesta(404, { message: 'No existe el pedido.' });
  }
  const { estrellas, comentario } = (cuerpo ?? {}) as { estrellas?: unknown; comentario?: unknown };
  if (typeof estrellas !== 'number' || !Number.isInteger(estrellas) || estrellas < 1 || estrellas > 5) {
    return respuesta(422, { message: 'Las estrellas van de 1 a 5.', errors: { estrellas: ['Las estrellas van de 1 a 5.'] } });
  }
  const guardada = { estrellas, comentario: typeof comentario === 'string' && comentario.trim() !== '' ? comentario.trim() : null };
  if (destino === 'calificacion') {
    if (pedido.servicio) {
      return respuesta(409, { message: 'Este pedido ya está calificado.' });
    }
    pedido.servicio = guardada;
  } else {
    if (!pedido.conRepartidor) {
      return respuesta(409, { message: 'Este pedido no tiene repartidor que calificar.' });
    }
    if (pedido.repartidor) {
      return respuesta(409, { message: 'El repartidor de este pedido ya está calificado.' });
    }
    pedido.repartidor = guardada;
  }
  return respuesta(201, { calificacion: guardada });
}

function servidor() {
  fetchFalso.mockImplementation(async (url: string, opciones: RequestInit = {}) => {
    const ruta = url.slice(BASE.length);
    const metodo = opciones.method ?? 'GET';
    const cabeceras = (opciones.headers ?? {}) as Record<string, string>;
    if (cabeceras.Authorization !== `Bearer ${TOKEN}`) {
      return respuesta(401, { message: 'Unauthenticated.' });
    }
    if (ruta === '/cuenta') {
      return respuesta(200, { usuario: USUARIO });
    }
    if (ruta.startsWith('/lavanderias/cercanas')) {
      return respuesta(200, { lavanderias: [] });
    }
    if (metodo === 'GET' && ruta === '/pedidos') {
      return respuesta(200, { pedidos: [...pedidos.values()].map(comoSale) });
    }
    const partes = /^\/pedidos\/([^/]+)\/(calificacion|calificacion-del-repartidor)$/.exec(ruta);
    if (metodo === 'POST' && partes) {
      const destino = partes[2] as 'calificacion' | 'calificacion-del-repartidor';
      const cuerpo = typeof opciones.body === 'string' ? JSON.parse(opciones.body) : undefined;
      const otra = contestar?.(destino, cuerpo);
      return otra !== undefined && otra !== null ? otra : calificar(partes[1], destino, cuerpo);
    }
    throw new Error(`El servidor falso no esperaba ${metodo} ${ruta}`);
  });
}

/** Las calificaciones que mandó la app, con su ruta y su cuerpo, en orden. */
function mandadas(): { ruta: string; cuerpo: unknown }[] {
  return fetchFalso.mock.calls
    .filter(([, opciones]: [string, RequestInit | undefined]) => opciones?.method === 'POST')
    .map(([url, opciones]: [string, RequestInit]) => ({ ruta: url.slice(BASE.length), cuerpo: JSON.parse(opciones.body as string) }));
}

async function abrirMisPedidos(plataforma: Plataforma) {
  jest.replaceProperty(Platform, 'OS', plataforma);
  await comprobarInstalacion();
  await marcarBienvenidaVista();
  await guardarToken(TOKEN);
  await renderRouter(APP, { initialUrl: '/pedidos' });
  await screen.findByTestId(`pedido-${CON_REPARTIDOR}`);
}

/** Desde "Mis pedidos", toca el enlace de calificar de ese pedido. */
async function abrirLaCalificacion(plataforma: Plataforma, enlace: string, id: string) {
  await abrirMisPedidos(plataforma);
  await fireEvent.press(screen.getByRole('link', { name: enlace }));
  await waitFor(() => expect(screen).toHavePathname(`/pedido/calificacion/${id}`));
}

function estrella(grupo: 'estrellas' | 'estrellas-del-repartidor', numero: number) {
  return within(screen.getByTestId(grupo)).getByRole('radio', { name: numero === 1 ? '1 estrella' : `${numero} estrellas` });
}

function boton(nombre: string) {
  return within(screen.getByTestId('acciones')).getByRole('button', { name: nombre });
}

const PREGUNTA_DEL_SERVICIO = '¿Cómo estuvo el servicio?';
const PREGUNTA_DEL_REPARTIDOR = '¿Cómo estuvo quien recogió y entregó tu ropa?';
const COMENTARIO_DEL_REPARTIDOR = 'Comentario sobre la recolección y la entrega (opcional)';

beforeEach(() => {
  almacen.__vaciar();
  process.env.EXPO_PUBLIC_API_URL = BASE;
  process.env.EXPO_PUBLIC_NOMBRE_APP = 'Nombre de prueba historial-quien-recibe';
  fetchFalso = jest.fn();
  global.fetch = fetchFalso as unknown as typeof fetch;
  pedidos = new Map(guardados().map((pedido) => [pedido.id_publico, pedido]));
  contestar = null;
  servidor();
});

afterEach(() => {
  for (const [variable, original] of [
    ['EXPO_PUBLIC_API_URL', direccionOriginal],
    ['EXPO_PUBLIC_NOMBRE_APP', nombreOriginal],
  ] as const) {
    if (original === undefined) {
      delete process.env[variable];
    } else {
      process.env[variable] = original;
    }
  }
  global.fetch = fetchOriginal;
  jest.restoreAllMocks();
});

describe('historial-E11: a quién califica el usuario', () => {
  test.each(PLATAFORMAS)(
    'historial-E11 — (%s) "Mis pedidos" ofrece calificar lo que falta de cada pedido, y nada en el que ya tiene las dos',
    async (plataforma) => {
      await abrirMisPedidos(plataforma);

      // Faltan las dos: "Calificar".
      expect(screen.getByRole('link', { name: 'Calificar el pedido 3HT8W2QZ' })).toBeOnTheScreen();
      // Solo falta el repartidor: el servicio dice sus estrellas y el enlace es para el repartidor.
      const soloElRepartidor = within(screen.getByTestId(`calificacion-${SOLO_FALTA_EL_REPARTIDOR}`));
      expect(soloElRepartidor.getByText('Calificaste 4 de 5')).toBeOnTheScreen();
      expect(screen.getByRole('link', { name: 'Calificar al repartidor del pedido 9PL4X7RB' })).toBeOnTheScreen();
      expect(soloElRepartidor.getByText('Calificar al repartidor')).toBeOnTheScreen();
      // Las dos hechas: las dos se dicen y no hay enlace.
      const calificado = within(screen.getByTestId(`calificacion-${CALIFICADO}`));
      expect(calificado.getByText('Calificaste 5 de 5')).toBeOnTheScreen();
      expect(calificado.getByText('Al repartidor, 3 de 5')).toHaveAccessibleName(
        'Calificaste al repartidor con 3 de 5 estrellas',
      );
      expect(calificado.queryByRole('link')).not.toBeOnTheScreen();
    },
  );

  test.each(PLATAFORMAS)(
    'historial-E11 — (%s) con las dos por calificar, la pantalla pide la del servicio y la del repartidor, y basta una estrella en cualquiera',
    async (plataforma) => {
      await abrirLaCalificacion(plataforma, 'Calificar el pedido 3HT8W2QZ', CON_REPARTIDOR);

      expect(screen.getByText('Puedes calificar a uno o a los dos.')).toBeOnTheScreen();
      expect(screen.getByText(PREGUNTA_DEL_SERVICIO)).toBeOnTheScreen();
      expect(screen.getByText(PREGUNTA_DEL_REPARTIDOR)).toBeOnTheScreen();
      expect(screen.getByLabelText('Comentario (opcional)')).toBeOnTheScreen();
      expect(screen.getByLabelText(COMENTARIO_DEL_REPARTIDOR)).toBeOnTheScreen();
      const sinEstrellas = boton('Elige al menos una estrella');
      expect(sinEstrellas).toBeDisabled();

      await fireEvent.press(estrella('estrellas-del-repartidor', 2));

      expect(boton('Enviar calificación')).toBeEnabled();
      expect(estrella('estrellas-del-repartidor', 2)).toBeChecked();
      expect(estrella('estrellas', 2)).not.toBeChecked();
    },
  );

  test('historial-E11 — si solo califica al repartidor, solo manda esa, y el pedido sigue ofreciendo calificar el servicio', async () => {
    await abrirLaCalificacion('android', 'Calificar el pedido 3HT8W2QZ', CON_REPARTIDOR);

    await fireEvent.press(estrella('estrellas-del-repartidor', 5));
    await fireEvent.press(boton('Enviar calificación'));

    await waitFor(() => expect(screen).toHavePathname('/pedidos'));
    expect(mandadas()).toEqual([
      { ruta: `/pedidos/${CON_REPARTIDOR}/calificacion-del-repartidor`, cuerpo: { estrellas: 5, comentario: null } },
    ]);
    const tarjeta = within(screen.getByTestId(`calificacion-${CON_REPARTIDOR}`));
    expect(await tarjeta.findByText('Al repartidor, 5 de 5')).toBeOnTheScreen();
    expect(screen.getByRole('link', { name: 'Calificar el pedido 3HT8W2QZ' })).toBeOnTheScreen();
  });
});

describe('historial-E14: el usuario califica también al repartidor', () => {
  test.each(PLATAFORMAS)(
    'historial-E14 — (%s) con las dos, manda primero la del servicio y luego la del repartidor, cada una con su comentario, y el historial muestra las dos',
    async (plataforma) => {
      await abrirLaCalificacion(plataforma, 'Calificar el pedido 3HT8W2QZ', CON_REPARTIDOR);

      await fireEvent.press(estrella('estrellas', 4));
      await fireEvent.press(estrella('estrellas-del-repartidor', 5));
      await fireEvent.changeText(screen.getByLabelText(COMENTARIO_DEL_REPARTIDOR), 'Muy amable y puntual.');
      await fireEvent.press(boton('Enviar calificación'));

      await waitFor(() => expect(screen).toHavePathname('/pedidos'));
      expect(mandadas()).toEqual([
        { ruta: `/pedidos/${CON_REPARTIDOR}/calificacion`, cuerpo: { estrellas: 4, comentario: null } },
        {
          ruta: `/pedidos/${CON_REPARTIDOR}/calificacion-del-repartidor`,
          cuerpo: { estrellas: 5, comentario: 'Muy amable y puntual.' },
        },
      ]);
      const tarjeta = within(screen.getByTestId(`calificacion-${CON_REPARTIDOR}`));
      expect(await tarjeta.findByText('Calificaste 4 de 5')).toBeOnTheScreen();
      expect(tarjeta.getByText('Al repartidor, 5 de 5')).toBeOnTheScreen();
      expect(tarjeta.queryByRole('link')).not.toBeOnTheScreen();
    },
  );

  test.each(PLATAFORMAS)(
    'historial-E14 — (%s) con el servicio ya calificado, "Calificar al repartidor" pide solo la del repartidor',
    async (plataforma) => {
      await abrirLaCalificacion(plataforma, 'Calificar al repartidor del pedido 9PL4X7RB', SOLO_FALTA_EL_REPARTIDOR);

      expect(screen.getByText(PREGUNTA_DEL_REPARTIDOR)).toBeOnTheScreen();
      expect(screen.queryByText(PREGUNTA_DEL_SERVICIO)).not.toBeOnTheScreen();
      expect(screen.queryByText('Puedes calificar a uno o a los dos.')).not.toBeOnTheScreen();
      expect(boton('Elige una estrella')).toBeDisabled();

      await fireEvent.press(estrella('estrellas-del-repartidor', 3));
      await fireEvent.press(boton('Enviar calificación'));

      await waitFor(() => expect(screen).toHavePathname('/pedidos'));
      expect(mandadas()).toEqual([
        { ruta: `/pedidos/${SOLO_FALTA_EL_REPARTIDOR}/calificacion-del-repartidor`, cuerpo: { estrellas: 3, comentario: null } },
      ]);
    },
  );

  test('historial-E14 — si la del servicio se guarda y la del repartidor no (422), la pantalla sigue solo con la del repartidor, con el error junto a su campo, y al reintentar no manda otra vez la del servicio', async () => {
    const largo = 'El comentario no puede pasar de 1000 caracteres.';
    contestar = (destino) =>
      destino === 'calificacion-del-repartidor' ? respuesta(422, { message: largo, errors: { comentario: [largo] } }) : undefined;
    await abrirLaCalificacion('ios', 'Calificar el pedido 3HT8W2QZ', CON_REPARTIDOR);

    await fireEvent.press(estrella('estrellas', 4));
    await fireEvent.press(estrella('estrellas-del-repartidor', 5));
    await fireEvent.changeText(screen.getByLabelText(COMENTARIO_DEL_REPARTIDOR), 'x'.repeat(1001));
    await fireEvent.press(boton('Enviar calificación'));

    expect(await within(screen.getByTestId('campo-comentario-del-repartidor')).findByText(largo)).toBeOnTheScreen();
    expect(screen.queryByText(PREGUNTA_DEL_SERVICIO)).not.toBeOnTheScreen();
    expect(screen).toHavePathname(`/pedido/calificacion/${CON_REPARTIDOR}`);

    contestar = null;
    await fireEvent.changeText(screen.getByLabelText(COMENTARIO_DEL_REPARTIDOR), 'Amable.');
    await fireEvent.press(boton('Enviar calificación'));

    await waitFor(() => expect(screen).toHavePathname('/pedidos'));
    expect(mandadas().map(({ ruta }) => ruta)).toEqual([
      `/pedidos/${CON_REPARTIDOR}/calificacion`,
      `/pedidos/${CON_REPARTIDOR}/calificacion-del-repartidor`,
      `/pedidos/${CON_REPARTIDOR}/calificacion-del-repartidor`,
    ]);
    expect(pedidos.get(CON_REPARTIDOR)?.repartidor).toEqual({ estrellas: 5, comentario: 'Amable.' });
  });
});

describe('historial-E15: al repartidor se le califica una sola vez', () => {
  test('historial-E15 — si el servidor dice que ya está calificado (409), dice su mensaje y no vuelve a la lista', async () => {
    contestar = (destino) =>
      destino === 'calificacion-del-repartidor'
        ? respuesta(409, { message: 'El repartidor de este pedido ya está calificado.' })
        : undefined;
    await abrirLaCalificacion('android', 'Calificar al repartidor del pedido 9PL4X7RB', SOLO_FALTA_EL_REPARTIDOR);

    await fireEvent.press(estrella('estrellas-del-repartidor', 5));
    await fireEvent.press(boton('Enviar calificación'));

    expect(await screen.findByRole('alert')).toHaveTextContent('El repartidor de este pedido ya está calificado.');
    expect(screen).toHavePathname(`/pedido/calificacion/${SOLO_FALTA_EL_REPARTIDOR}`);
  });
});

describe('historial-E16: sin repartidor que lo entregara, no se ofrece', () => {
  test.each(PLATAFORMAS)(
    'historial-E16 — (%s) el pedido sin repartidor ofrece solo la del servicio, y su pantalla no pide la del repartidor',
    async (plataforma) => {
      await abrirLaCalificacion(plataforma, 'Calificar el pedido 5MN3K8TD', SIN_REPARTIDOR);

      expect(screen.getByText(PREGUNTA_DEL_SERVICIO)).toBeOnTheScreen();
      expect(screen.queryByText(PREGUNTA_DEL_REPARTIDOR)).not.toBeOnTheScreen();
      expect(screen.queryByTestId('estrellas-del-repartidor')).not.toBeOnTheScreen();

      await fireEvent.press(estrella('estrellas', 5));
      await fireEvent.press(boton('Enviar calificación'));

      await waitFor(() => expect(screen).toHavePathname('/pedidos'));
      expect(mandadas()).toEqual([{ ruta: `/pedidos/${SIN_REPARTIDOR}/calificacion`, cuerpo: { estrellas: 5, comentario: null } }]);
      const tarjeta = within(screen.getByTestId(`calificacion-${SIN_REPARTIDOR}`));
      expect(await tarjeta.findByText('Calificaste 5 de 5')).toBeOnTheScreen();
      expect(tarjeta.queryByRole('link')).not.toBeOnTheScreen();
    },
  );
});
