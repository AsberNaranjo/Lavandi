// Spec: openspec/changes/pago/specs/pago/spec.md, pago-E31 (tarea 7.4). Un pedido que espera su pago ya no desaparece
// (C-296: en el teléfono de Arthur, al cerrar el checkout no había cómo volver a pagar). "Mis pedidos" lo muestra sin
// folio, "Por pagar", con "Pagar" y su monto, y su detalle también lleva a pagar; los dos abren la misma pantalla de
// pago, que dice el total. Si su hora de recolección ya pasó, ya no se paga y lo dicen. Un pedido por pagar no se
// cancela (estados-E30): su detalle no ofrece cancelar.
//
// Se abre la app real, con las rutas de movil/app/ (ADR-0017), en iPhone y en Android, con el servidor simulado con el
// contrato de GET /api/pedidos y GET /api/pedidos/{id_publico} (servidor/app/Http/Controllers/Api/PedidosController.php).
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
const BASE = 'http://api.prueba.invalid/historial-por-pagar';
const TOKEN = 'token-historial-por-pagar';
const USUARIO = { id_publico: '01JD0000000000000000000000', correo: 'persona@ejemplo.com', rol: 'usuario' };
const PLATAFORMAS = ['ios', 'android'] as const;
type Plataforma = (typeof PLATAFORMAS)[number];

const LAVANDERIA = { id_publico: '01jd8x6m3v2c9q4w5e7r8t0yc1', nombre: 'Lavandería de prueba por pagar' };
const POR_PAGAR = { codigo: 'por_pagar', nombre: 'Por pagar', visible_usuario: false };
const CINCO = [
  ['confirmado', 'Confirmado'],
  ['recolectado', 'Recolectado'],
  ['en_proceso', 'En proceso'],
  ['listo', 'Listo'],
  ['entregado', 'Entregado'],
].map(([codigo, nombre]) => ({ codigo, nombre, ocurrido_en: null }));

const ID = '01jd8x6m3v2c9q4w5e7r8t0yp9';
const SE_PUEDE = { monto: '99.00', se_puede: true, motivo: null };
const HORA_PASADA = { monto: '99.00', se_puede: false, motivo: 'hora_de_recoleccion_pasada' };

const COPIA = {
  alias: 'Casa',
  calle: 'Calle de prueba',
  numero_exterior: '123',
  numero_interior: null,
  colonia: 'Colonia de prueba',
  codigo_postal: null,
  municipio: 'Municipio de prueba',
  referencias: null,
};

/** El pedido por pagar en la lista de GET /api/pedidos. */
function enLaLista(porPagar: unknown) {
  return {
    id_publico: ID,
    folio: null,
    fecha: '2026-12-03',
    lavanderia: LAVANDERIA,
    estado: POR_PAGAR,
    calificacion: null,
    por_pagar: porPagar,
  };
}

/** El mismo pedido en GET /api/pedidos/{id_publico}: lo leen su detalle y la pantalla de pago. */
function elPedido(porPagar: unknown) {
  return {
    id_publico: ID,
    folio: null,
    confirmado_en: null,
    cancelado_en: null,
    estado: POR_PAGAR,
    seguimiento: CINCO,
    lavanderia: LAVANDERIA,
    servicios: [
      {
        codigo: 'estandar',
        nombre: 'Lavado estándar',
        unidad: { codigo: 'kg', nombre: 'kilo' },
        precio_unitario: '18.00',
        cantidad_estimada: '5.50',
        monto_estimado: '99.00',
      },
    ],
    zona_horaria: 'America/Mexico_City',
    ventana: {
      inicio: '2026-12-03T11:00:00-06:00',
      fin: '2026-12-03T12:00:00-06:00',
      fecha: '2026-12-03',
      hora_inicio: '11:00',
      hora_fin: '12:00',
    },
    recogida: COPIA,
    entrega: COPIA,
    monto_estimado: '99.00',
    envio: null,
    // Mientras espera su pago no se cancela (estados-E30).
    cancelacion: { se_puede: false, motivo: 'estado', limite: '2026-12-03T10:30:00-06:00', hora_limite: '10:30' },
    reembolso: null,
    por_pagar: porPagar,
  };
}

// La simulación de __mocks__/, la misma instancia que importa la app.
const almacen = SecureStore as unknown as { __vaciar(): void };

const direccionOriginal = process.env.EXPO_PUBLIC_API_URL;
const nombreOriginal = process.env.EXPO_PUBLIC_NOMBRE_APP;
const fetchOriginal = global.fetch;
let fetchFalso: jest.Mock;

function respuesta(status: number, cuerpo: unknown) {
  return { ok: status >= 200 && status < 300, status, json: async () => cuerpo };
}

function servidor(porPagar: unknown) {
  fetchFalso.mockImplementation(async (url: string, opciones: RequestInit = {}) => {
    const ruta = url.slice(BASE.length);
    const cabeceras = (opciones.headers ?? {}) as Record<string, string>;
    if (cabeceras.Authorization !== `Bearer ${TOKEN}`) {
      return respuesta(401, { message: 'Unauthenticated.' });
    }
    if (ruta === '/cuenta') {
      return respuesta(200, { usuario: USUARIO });
    }
    if (ruta === '/pedidos') {
      return respuesta(200, { pedidos: [enLaLista(porPagar)] });
    }
    if (ruta === `/pedidos/${ID}`) {
      return respuesta(200, { pedido: elPedido(porPagar) });
    }
    throw new Error(`El servidor falso no esperaba ${ruta}`);
  });
}

async function abrirEn(plataforma: Plataforma, direccion: string) {
  jest.replaceProperty(Platform, 'OS', plataforma);
  await comprobarInstalacion();
  await marcarBienvenidaVista();
  await guardarToken(TOKEN);
  await renderRouter(APP, { initialUrl: direccion });
}

beforeEach(() => {
  almacen.__vaciar();
  process.env.EXPO_PUBLIC_API_URL = BASE;
  process.env.EXPO_PUBLIC_NOMBRE_APP = 'Nombre de prueba historial-por-pagar';
  fetchFalso = jest.fn();
  global.fetch = fetchFalso as unknown as typeof fetch;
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

describe('pago-E31: un pedido por pagar se paga desde "Mis pedidos"', () => {
  test.each(PLATAFORMAS)(
    'pago-E31 — (%s) "Mis pedidos" muestra el pedido por pagar sin folio, con la insignia "Por pagar" y "Pagar $99.00", que abre la pantalla de pago con su total',
    async (plataforma) => {
      servidor(SE_PUEDE);
      await abrirEn(plataforma, '/pedidos');

      const tarjeta = within(await screen.findByTestId(`pedido-${ID}`));
      expect(tarjeta.getByText('Pedido por pagar')).toBeOnTheScreen();
      expect(within(tarjeta.getByTestId('estado-del-pedido')).getByText('Por pagar')).toBeOnTheScreen();
      expect(screen.getByRole('button', { name: 'Pedido por pagar, Lavandería de prueba por pagar, Jueves 3 de diciembre, Por pagar' })).toBeOnTheScreen();

      await fireEvent.press(within(screen.getByTestId(`por-pagar-${ID}`)).getByRole('button', { name: 'Pagar $99.00' }));

      await waitFor(() => expect(screen).toHavePathname(`/pedido/pago/${ID}`));
      const total = within(await screen.findByTestId('total-a-pagar'));
      expect(total.getByText('$99.00')).toBeOnTheScreen();
      expect(total.getByText('Precio estimado por 5.5 kg de Lavado estándar. No incluye el envío.')).toBeOnTheScreen();
    },
  );

  test('pago-E31 — si su hora de recolección ya pasó, la lista lo dice y no ofrece pagar', async () => {
    servidor(HORA_PASADA);
    await abrirEn('android', '/pedidos');

    const pie = within(await screen.findByTestId(`por-pagar-${ID}`));
    expect(pie.getByText('Su hora de recolección ya pasó. Haz un pedido nuevo.')).toBeOnTheScreen();
    expect(pie.queryByRole('button')).not.toBeOnTheScreen();
  });
});

describe('pago-E31: el detalle de un pedido por pagar lleva a pagar', () => {
  test.each(PLATAFORMAS)(
    'pago-E31 — (%s) el detalle dice que el pedido espera su pago, su precio estimado sin el envío y "Pagar $99.00", que abre la pantalla de pago; no ofrece cancelarlo',
    async (plataforma) => {
      servidor(SE_PUEDE);
      await abrirEn(plataforma, `/pedido/seguimiento/${ID}`);

      const bloque = within(await screen.findByTestId('por-pagar'));
      expect(bloque.getByText('Este pedido espera su pago')).toBeOnTheScreen();
      expect(bloque.getByText('No pasamos por tu ropa hasta que esté pagado.')).toBeOnTheScreen();
      expect(bloque.getByText('$99.00')).toBeOnTheScreen();
      expect(bloque.getByText('No incluye el envío.')).toBeOnTheScreen();
      expect(screen.queryByRole('button', { name: 'Cancelar pedido' })).not.toBeOnTheScreen();

      await fireEvent.press(bloque.getByRole('button', { name: 'Pagar $99.00' }));

      await waitFor(() => expect(screen).toHavePathname(`/pedido/pago/${ID}`));
      expect(await screen.findByRole('button', { name: 'Pagar' })).toBeEnabled();
    },
  );

  test('pago-E31 — con su hora de recolección pasada, el detalle dice por qué ya no se paga, sin botón', async () => {
    servidor(HORA_PASADA);
    await abrirEn('ios', `/pedido/seguimiento/${ID}`);

    const bloque = within(await screen.findByTestId('por-pagar'));
    expect(bloque.getByText('Su hora de recolección ya pasó. Haz un pedido nuevo.')).toBeOnTheScreen();
    expect(bloque.queryByRole('button')).not.toBeOnTheScreen();
  });

  test('pago-E31 — un pedido ya pagado no muestra nada de esto', async () => {
    servidor(null);
    await abrirEn('android', `/pedido/seguimiento/${ID}`);

    await screen.findByText('Lavandería de prueba por pagar');
    expect(screen.queryByTestId('por-pagar')).not.toBeOnTheScreen();
  });
});
