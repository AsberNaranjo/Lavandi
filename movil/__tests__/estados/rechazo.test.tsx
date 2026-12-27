// Spec: openspec/changes/estados-del-pedido/specs/estados/spec.md, estados-E19; openspec/changes/pago/specs/pago/
// spec.md, pago-E25. Lo que ve el usuario de su pedido que la lavandería rechazó con su motivo (Módulo B #2), en la
// lectura provisional de DD-103: el pedido termina y se le devuelve todo lo pagado (src/estados/PedidoRechazado.tsx).
//
// - "La lavandería no pudo tomar tu pedido", con lo que escribió la lavandería;
// - cómo va la devolución de su pago, como en el cancelado, con el camino a Ayuda si no es automática o falló;
// - sin "Cancelar pedido" y sin estado actual en el seguimiento.
//
// Se abre la app real, con las rutas de movil/app/ (ADR-0017), con el servidor simulado con el contrato de
// servidor/app/Http/Controllers/Api/PedidosController.php ("rechazo" y "reembolso").
import path from 'node:path';

import { renderRouter, screen, within } from 'expo-router/testing-library';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

import { marcarBienvenidaVista } from '../../src/bienvenida/vista';
import { comprobarInstalacion } from '../../src/instalacion/marca';
import { guardarToken } from '../../src/sesion/almacen';

jest.setTimeout(60_000);

const APP = path.resolve(__dirname, '..', '..', 'app');
const BASE = 'http://api.prueba.invalid/estados-rechazo';
const TOKEN = 'token-estados-rechazo';
const USUARIO = {
  id_publico: '01JD0000000000000000000000',
  correo: 'persona@ejemplo.com',
  rol: 'usuario',
};
const ID = '01jd8x6m3v2c9q4w5e7r8t0y1z';
const MOTIVO = 'Hoy no tenemos lugar para más ropa.';
const PLATAFORMAS = ['ios', 'android'] as const;
type Plataforma = (typeof PLATAFORMAS)[number];

const CINCO = [
  ['confirmado', 'Confirmado'],
  ['recolectado', 'Recolectado'],
  ['en_proceso', 'En proceso'],
  ['listo', 'Listo'],
  ['entregado', 'Entregado'],
] as const;

type Reembolso = {
  estado: 'reembolsado' | 'pendiente' | 'fallido';
  metodo: 'tarjeta' | 'efectivo';
};

/** El pedido rechazado como lo da el servidor, con su motivo y su devolución. */
function rechazado(reembolso: Reembolso | null, motivo: string | null = MOTIVO) {
  return {
    id_publico: ID,
    folio: '7KQ2M9XA',
    confirmado_en: '2026-12-03T15:00:00Z',
    cancelado_en: null,
    estado: {
      codigo: 'rechazado',
      nombre: 'Rechazado',
      visible_usuario: false,
    },
    seguimiento: CINCO.map(([codigo, nombre], indice) => ({
      codigo,
      nombre,
      ocurrido_en: indice === 0 ? '2026-12-03T09:00:00-06:00' : null,
    })),
    lavanderia: {
      id_publico: '01jd8x6m3v2c9q4w5e7r8t0y1u',
      nombre: 'Lavandería de prueba',
    },
    zona_horaria: 'America/Mexico_City',
    monto_estimado: null,
    envio: null,
    cancelacion: {
      se_puede: false,
      motivo: 'estado',
      limite: '2026-12-03T10:30:00-06:00',
      hora_limite: '10:30',
    },
    reembolso: reembolso && {
      ...reembolso,
      monto: '180.00',
      reembolsado_en: null,
    },
    rechazo: { motivo, rechazado_en: '2026-12-03T15:30:00Z' },
  };
}

const almacen = SecureStore as unknown as { __vaciar(): void };
const direccionOriginal = process.env.EXPO_PUBLIC_API_URL;
const fetchOriginal = global.fetch;
let elPedido: unknown;

function respuestaHttp(status: number, cuerpo: unknown) {
  return {
    ok: status >= 200 && status < 300,
    status,
    json: async () => cuerpo,
  };
}

async function abrirElDetalle(plataforma: Plataforma) {
  jest.replaceProperty(Platform, 'OS', plataforma);
  await comprobarInstalacion();
  await marcarBienvenidaVista();
  await guardarToken(TOKEN);
  await renderRouter(APP, { initialUrl: `/pedido/seguimiento/${ID}` });
  await screen.findByTestId('seguimiento');
}

beforeEach(() => {
  almacen.__vaciar();
  process.env.EXPO_PUBLIC_API_URL = BASE;
  global.fetch = jest.fn(async (url: string, opciones: RequestInit = {}) => {
    const ruta = url.slice(BASE.length);
    if (ruta === '/cuenta') {
      return respuestaHttp(200, { usuario: USUARIO });
    }
    if (ruta === `/pedidos/${ID}` && opciones.method === 'GET') {
      return respuestaHttp(200, { pedido: elPedido });
    }
    if (ruta === '/soporte') {
      return respuestaHttp(200, { whatsapp: null });
    }
    throw new Error(`El servidor falso no esperaba ${opciones.method} ${ruta}`);
  }) as unknown as typeof fetch;
});

afterEach(() => {
  if (direccionOriginal === undefined) {
    delete process.env.EXPO_PUBLIC_API_URL;
  } else {
    process.env.EXPO_PUBLIC_API_URL = direccionOriginal;
  }
  global.fetch = fetchOriginal;
  jest.restoreAllMocks();
});

describe('estados-E19: lo que ve el usuario de su pedido rechazado', () => {
  test.each(PLATAFORMAS)(
    'estados-E19 y pago-E25 — (%s) dice que la lavandería no pudo tomarlo, con su motivo y la devolución a la tarjeta; sin "Cancelar pedido" ni estado actual',
    async (plataforma) => {
      elPedido = rechazado({ estado: 'reembolsado', metodo: 'tarjeta' });
      await abrirElDetalle(plataforma);

      const tarjeta = await screen.findByTestId('pedido-rechazado');
      expect(
        within(tarjeta).getByRole('header', {
          name: 'La lavandería no pudo tomar tu pedido',
        }),
      ).toBeOnTheScreen();
      expect(within(tarjeta).getByText(`Lo que nos dijo la lavandería: ${MOTIVO}`)).toBeOnTheScreen();
      expect(
        within(tarjeta).getByText('Ya hicimos la devolución de $180.00 a la tarjeta con que pagaste.'),
      ).toBeOnTheScreen();
      expect(
        within(tarjeta).getByText('Puedes hacer otro pedido con otra lavandería cuando quieras.'),
      ).toBeOnTheScreen();
      expect(within(tarjeta).queryByText('Ir a Ayuda')).not.toBeOnTheScreen();
      expect(screen.queryByRole('button', { name: 'Cancelar pedido' })).not.toBeOnTheScreen();
      expect(screen.queryByTestId('pedido-cancelado')).not.toBeOnTheScreen();
      // Fuera de los cinco, ningún paso es el actual (estados-E02). Lo que ya ocurrió nunca dice "Pendiente"
      // (src/estados/seguimiento.ts): Confirmado queda cumplido, con su hora y, si no es de hoy, su día; los otros
      // cuatro, que no llegaron, siguen pendientes.
      expect(screen.getByTestId('paso-confirmado')).toHaveAccessibleName(/^Confirmado, cumplido, (.+, )?09:00$/);
      CINCO.slice(1).forEach(([codigo, nombre]) =>
        expect(screen.getByTestId(`paso-${codigo}`)).toHaveAccessibleName(`${nombre}, pendiente`),
      );
    },
  );

  test.each([
    [
      { estado: 'pendiente', metodo: 'efectivo' },
      'Pagaste en efectivo en OXXO, así que la devolución de $180.00 no es automática: la hace soporte. Si tienes ' +
        'dudas, escríbenos en Ayuda.',
      true,
    ],
    [
      { estado: 'fallido', metodo: 'tarjeta' },
      'No se pudo hacer la devolución de $180.00. Escríbenos en Ayuda para resolverlo.',
      true,
    ],
    [
      { estado: 'pendiente', metodo: 'tarjeta' },
      'Estamos haciendo la devolución de $180.00 a la tarjeta con que pagaste.',
      false,
    ],
  ] as const)(
    'pago-E25 — con la devolución %o dice cómo va, y lleva a Ayuda si no es automática o falló',
    async (reembolso, texto, conAyuda) => {
      elPedido = rechazado(reembolso);
      await abrirElDetalle('android');

      const tarjeta = await screen.findByTestId('pedido-rechazado');
      expect(within(tarjeta).getByText(texto)).toBeOnTheScreen();
      expect(within(tarjeta).queryAllByText('Ir a Ayuda')).toHaveLength(conAyuda ? 1 : 0);
    },
  );

  test('estados-E19 — sin motivo ni devolución, solo dice que la lavandería no pudo tomarlo', async () => {
    elPedido = rechazado(null, null);
    await abrirElDetalle('ios');

    const tarjeta = await screen.findByTestId('pedido-rechazado');
    expect(within(tarjeta).getByText('La lavandería no pudo tomar tu pedido')).toBeOnTheScreen();
    expect(within(tarjeta).queryByTestId('motivo-del-rechazo')).not.toBeOnTheScreen();
    expect(within(tarjeta).queryByTestId('devolucion')).not.toBeOnTheScreen();
  });
});
