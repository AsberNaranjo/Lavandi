// Spec: openspec/changes/estados-del-pedido/specs/estados/spec.md, estados-E20, estados-E31 y estados-E32 (tarea 7.2).
// La cancelación del pedido por su dueño, en el detalle del pedido, debajo del seguimiento (C-259 y C-289, que cierran
// DD-016; src/estados/CancelacionDelPedido.tsx):
//
// - con el pedido que el servidor dice que se puede cancelar, "Cancelar pedido" pide confirmarlo con la regla en palabras
//   llanas y, al confirmarlo, manda POST /api/pedidos/{id_publico}/cancelar y muestra el pedido cancelado (E31);
// - pasada la hora, no hay botón: dice por qué y lleva a Ayuda con el pedido (E32);
// - el pedido cancelado dice que lo está y cómo va la devolución de su pago, sin estado actual en el seguimiento (E20).
//
// Se abre la app real, con las rutas de movil/app/ (ADR-0017), en iPhone y en Android, con el servidor simulado con el
// contrato de servidor/app/Http/Controllers/Api/CancelacionesController.php. En Jest no hay diálogo de la app: aquí se
// guarda el de la cancelación y la persona toca el botón que diga la prueba.
import path from 'node:path';

import { fireEvent, renderRouter, screen, waitFor, within } from 'expo-router/testing-library';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

import { MENSAJES } from '../../src/acceso/mensajes';
import { marcarBienvenidaVista } from '../../src/bienvenida/vista';
import { comprobarInstalacion } from '../../src/instalacion/marca';
import { guardarToken } from '../../src/sesion/almacen';
import { DialogoDeLaApp, type BotonDelDialogo } from '../../src/piezas/dialogoDeLaApp';

// La primera pantalla tarda más mientras Jest prepara el entorno.
jest.setTimeout(60_000);

const APP = path.resolve(__dirname, '..', '..', 'app');
const BASE = 'http://api.prueba.invalid/estados-cancelacion';
const TOKEN = 'token-estados-cancelacion';
const USUARIO = { id_publico: '01JD0000000000000000000000', correo: 'persona@ejemplo.com', rol: 'usuario' };
const ID = '01jd8x6m3v2c9q4w5e7r8t0y1z';
const RUTA_DEL_PEDIDO = `/pedidos/${ID}`;
const RUTA_DE_CANCELAR = `${RUTA_DEL_PEDIDO}/cancelar`;
const FOLIO = '7KQ2M9XA';
const PLATAFORMAS = ['ios', 'android'] as const;
type Plataforma = (typeof PLATAFORMAS)[number];

const CINCO = [
  ['confirmado', 'Confirmado'],
  ['recolectado', 'Recolectado'],
  ['en_proceso', 'En proceso'],
  ['listo', 'Listo'],
  ['entregado', 'Entregado'],
] as const;

type Cancelacion = { se_puede: boolean; motivo: 'fuera_de_plazo' | 'estado' | null };
type Reembolso = { estado: 'reembolsado' | 'pendiente' | 'fallido'; metodo: 'tarjeta' | 'efectivo' };

const SE_PUEDE: Cancelacion = { se_puede: true, motivo: null };
const FUERA_DE_PLAZO: Cancelacion = { se_puede: false, motivo: 'fuera_de_plazo' };
const POR_SU_ESTADO: Cancelacion = { se_puede: false, motivo: 'estado' };

/** El pedido como lo da el servidor: en Confirmado, o cancelado con su devolución. */
function pedido(
  codigo: 'confirmado' | 'recolectado' | 'cancelado',
  cancelacion: Cancelacion,
  reembolso: Reembolso | null = null,
) {
  const cancelado = codigo === 'cancelado';
  return {
    id_publico: ID,
    folio: FOLIO,
    confirmado_en: '2026-12-03T15:00:00Z',
    cancelado_en: cancelado ? '2026-12-03T16:00:00Z' : null,
    estado: cancelado
      ? { codigo: 'cancelado', nombre: 'Cancelado', visible_usuario: false }
      : { codigo, nombre: codigo === 'confirmado' ? 'Confirmado' : 'Recolectado', visible_usuario: true },
    seguimiento: CINCO.map(([paso, nombre], indice) => ({
      codigo: paso,
      nombre,
      ocurrido_en: indice === 0 || (codigo === 'recolectado' && indice === 1) ? '2026-12-03T09:00:00-06:00' : null,
    })),
    lavanderia: { id_publico: '01jd8x6m3v2c9q4w5e7r8t0y1u', nombre: 'Lavandería de prueba' },
    zona_horaria: 'America/Mexico_City',
    monto_estimado: null,
    envio: null,
    cancelacion: { ...cancelacion, limite: '2026-12-03T10:30:00-06:00', hora_limite: '10:30' },
    reembolso: reembolso && { ...reembolso, monto: '180.00', reembolsado_en: null },
  };
}

const CONFIRMADO = pedido('confirmado', SE_PUEDE);
const CANCELADO = pedido('cancelado', POR_SU_ESTADO, { estado: 'reembolsado', metodo: 'tarjeta' });

// La simulación de __mocks__/, la misma instancia que importa la app.
const almacen = SecureStore as unknown as { __vaciar(): void };

const direccionOriginal = process.env.EXPO_PUBLIC_API_URL;
const nombreOriginal = process.env.EXPO_PUBLIC_NOMBRE_APP;
const fetchOriginal = global.fetch;
let fetchFalso: jest.Mock;

/** Lo que tiene el servidor falso: el pedido que da GET y lo que responde POST cancelar. */
let elPedido: unknown;
let alCancelar: { status: number; cuerpo: unknown };

/** Los diálogos que se mostraron y el botón que toca la persona: el de la acción o el que deja todo como estaba. */
let dialogos: { titulo: string; texto: string | undefined; botones: (string | undefined)[] }[];
let respuesta: 'confirmar' | 'conservar';

function respuestaHttp(status: number, cuerpo: unknown) {
  return { ok: status >= 200 && status < 300, status, json: async () => cuerpo };
}

function servidor() {
  fetchFalso.mockImplementation(async (url: string, opciones: RequestInit = {}) => {
    const ruta = url.slice(BASE.length);
    const cabeceras = (opciones.headers ?? {}) as Record<string, string>;
    if (ruta === '/cuenta') {
      return respuestaHttp(200, { usuario: USUARIO });
    }
    if (cabeceras.Authorization !== `Bearer ${TOKEN}`) {
      return respuestaHttp(401, { message: 'Unauthenticated.' });
    }
    if (ruta === RUTA_DEL_PEDIDO && opciones.method === 'GET') {
      return respuestaHttp(200, { pedido: elPedido });
    }
    if (ruta === RUTA_DE_CANCELAR && opciones.method === 'POST') {
      return respuestaHttp(alCancelar.status, alCancelar.cuerpo);
    }
    if (ruta === '/soporte') {
      return respuestaHttp(200, { whatsapp: null });
    }
    throw new Error(`El servidor falso no esperaba ${opciones.method} ${ruta}`);
  });
}

/** Cuántas veces la app pidió cancelar y cuántas consultó el pedido. */
function peticiones(ruta: string, metodo: string): number {
  return fetchFalso.mock.calls.filter(
    ([url, opciones]: [string, RequestInit | undefined]) => url === `${BASE}${ruta}` && opciones?.method === metodo,
  ).length;
}

async function abrirElDetalle(plataforma: Plataforma) {
  jest.replaceProperty(Platform, 'OS', plataforma);
  await comprobarInstalacion();
  await marcarBienvenidaVista();
  await guardarToken(TOKEN);
  await renderRouter(APP, { initialUrl: `/pedido/seguimiento/${ID}` });
  await screen.findByTestId('seguimiento');
}

function botonDeCancelar() {
  return screen.getByRole('button', { name: 'Cancelar pedido' });
}

beforeEach(() => {
  // El día de las horas de prueba en la plaza: las de hoy van sin fecha (estados-E24).
  jest.useFakeTimers({ now: new Date('2026-12-03T12:00:00-06:00') });
  almacen.__vaciar();
  process.env.EXPO_PUBLIC_API_URL = BASE;
  process.env.EXPO_PUBLIC_NOMBRE_APP = 'Nombre de prueba estados-cancelacion';
  fetchFalso = jest.fn();
  global.fetch = fetchFalso as unknown as typeof fetch;
  elPedido = CONFIRMADO;
  alCancelar = { status: 200, cuerpo: { pedido: CANCELADO } };
  servidor();
  dialogos = [];
  respuesta = 'confirmar';
  jest.spyOn(DialogoDeLaApp, 'alert').mockImplementation((titulo, texto, botones: BotonDelDialogo[] = []) => {
    dialogos.push({ titulo: titulo ?? '', texto: texto ?? undefined, botones: botones.map((boton) => boton.text) });
    const tocado =
      respuesta === 'conservar'
        ? botones.find((boton) => boton.style === 'cancel')
        : botones.find((boton) => boton.style !== 'cancel');
    tocado?.onPress?.();
  });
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

describe('estados-E31: "Cancelar pedido" en el detalle, con la regla', () => {
  test.each(PLATAFORMAS)(
    'estados-E31 — (%s) pide confirmarlo con la regla en palabras llanas y, al confirmarlo, manda la cancelación con la sesión y muestra el pedido cancelado con su devolución',
    async (plataforma) => {
      await abrirElDetalle(plataforma);

      await fireEvent.press(botonDeCancelar());

      expect(dialogos).toEqual([
        {
          titulo: '¿Cancelar tu pedido?',
          texto:
            'Puedes cancelarlo hasta el jueves 3 de diciembre a las 10:30. Te devolvemos tu pago: si pagaste con tarjeta, a ' +
            'esa misma tarjeta; si pagaste en efectivo en OXXO, por medio de soporte. Ya cancelado, no se puede deshacer.',
          botones: ['No, conservarlo', 'Sí, cancelar'],
        },
      ]);
      const cancelado = await screen.findByTestId('pedido-cancelado');
      expect(within(cancelado).getByText('Pedido cancelado')).toBeOnTheScreen();
      expect(
        within(cancelado).getByText('Ya hicimos la devolución de $180.00 a la tarjeta con que pagaste.'),
      ).toBeOnTheScreen();
      expect(screen.queryByRole('button', { name: 'Cancelar pedido' })).not.toBeOnTheScreen();
      // El seguimiento queda en "Cancelado", después de lo que sí ocurrió (estados-E20, decisión del 2026-12-15).
      expect(screen.getByTestId('estado-actual')).toHaveTextContent('Cancelado');

      expect(fetchFalso).toHaveBeenCalledWith(
        `${BASE}${RUTA_DE_CANCELAR}`,
        expect.objectContaining({
          method: 'POST',
          headers: expect.objectContaining({ Authorization: `Bearer ${TOKEN}` }),
          body: undefined,
        }),
      );
      expect(peticiones(RUTA_DE_CANCELAR, 'POST')).toBe(1);
    },
  );

  test('estados-E31 — con "No, conservarlo" no se manda nada y el botón sigue', async () => {
    respuesta = 'conservar';
    await abrirElDetalle('android');

    await fireEvent.press(botonDeCancelar());

    expect(dialogos.map(({ titulo }) => titulo)).toEqual(['¿Cancelar tu pedido?']);
    expect(peticiones(RUTA_DE_CANCELAR, 'POST')).toBe(0);
    expect(botonDeCancelar()).toBeOnTheScreen();
  });

  test('estados-E31 — si el servidor ya no lo cancela, dice por qué y vuelve a consultar el pedido', async () => {
    alCancelar = {
      status: 409,
      cuerpo: { message: 'Ya pasó la hora para cancelar este pedido: se podía hasta las 10:30.', pedido: CONFIRMADO },
    };
    await abrirElDetalle('ios');
    const consultas = peticiones(RUTA_DEL_PEDIDO, 'GET');

    await fireEvent.press(botonDeCancelar());

    expect(await screen.findByText('Ya pasó la hora para cancelar este pedido: se podía hasta las 10:30.')).toBeOnTheScreen();
    await waitFor(() => expect(peticiones(RUTA_DEL_PEDIDO, 'GET')).toBeGreaterThan(consultas));
  });

  test('estados-E31 — sin conexión, el mensaje general de la app, y el botón se puede volver a tocar', async () => {
    await abrirElDetalle('android');
    fetchFalso.mockImplementationOnce(async () => {
      throw new TypeError('Network request failed');
    });

    await fireEvent.press(botonDeCancelar());

    expect(await screen.findByText(MENSAJES.sinConexion)).toBeOnTheScreen();
    expect(botonDeCancelar()).toBeEnabled();
  });
});

describe('estados-E32: pasado el límite, la app no ofrece cancelar', () => {
  test.each(PLATAFORMAS)(
    'estados-E32 — (%s) sin botón: dice que ya pasó la hora, hasta cuándo se podía, y lleva a Ayuda con el pedido',
    async (plataforma) => {
      elPedido = pedido('confirmado', FUERA_DE_PLAZO);
      await abrirElDetalle(plataforma);

      const aviso = screen.getByTestId('cancelacion-fuera-de-plazo');
      expect(screen.queryByRole('button', { name: 'Cancelar pedido' })).not.toBeOnTheScreen();
      expect(
        within(aviso).getByText(
          'Ya pasó la hora para cancelar este pedido: se podía hasta las 10:30. Si necesitas algo con tu pedido, ' +
            'escríbenos en Ayuda.',
        ),
      ).toBeOnTheScreen();

      await fireEvent.press(within(aviso).getByText('Ir a Ayuda'));

      await waitFor(() => expect(screen).toHavePathname('/ayuda'));
      expect(screen).toHaveSearchParams({ pedido: ID, folio: FOLIO });
    },
  );

  test('estados-E32 — en un pedido que ya no está en un estado que se cancele, como uno recolectado, no hay botón ni aviso', async () => {
    elPedido = pedido('recolectado', POR_SU_ESTADO);
    await abrirElDetalle('ios');

    expect(screen.queryByRole('button', { name: 'Cancelar pedido' })).not.toBeOnTheScreen();
    expect(screen.queryByTestId('cancelacion-fuera-de-plazo')).not.toBeOnTheScreen();
    expect(screen.queryByTestId('pedido-cancelado')).not.toBeOnTheScreen();
  });
});

describe('estados-E20: lo que ve el usuario de su pedido cancelado', () => {
  test.each([
    [{ estado: 'pendiente', metodo: 'tarjeta' }, 'Estamos haciendo la devolución de $180.00 a la tarjeta con que pagaste.', false],
    [
      { estado: 'pendiente', metodo: 'efectivo' },
      'Pagaste en efectivo en OXXO, así que la devolución de $180.00 no es automática: la hace soporte. Si tienes ' +
        'dudas, escríbenos en Ayuda.',
      true,
    ],
    [{ estado: 'fallido', metodo: 'tarjeta' }, 'No se pudo hacer la devolución de $180.00. Escríbenos en Ayuda para resolverlo.', true],
    // La administración ya la resolvió a mano (pago-E27).
    [{ estado: 'reembolsado', metodo: 'efectivo' }, 'Ya te devolvimos los $180.00 que pagaste en efectivo.', false],
  ] as const)(
    'estados-E20 — con la devolución %o dice cómo va, y lleva a Ayuda si no es automática o falló',
    async (reembolso, texto, conAyuda) => {
      elPedido = pedido('cancelado', POR_SU_ESTADO, reembolso);
      await abrirElDetalle('android');

      const cancelado = screen.getByTestId('pedido-cancelado');
      expect(within(cancelado).getByText('Pedido cancelado')).toBeOnTheScreen();
      expect(within(cancelado).getByText(texto)).toBeOnTheScreen();
      expect(within(cancelado).queryAllByText('Ir a Ayuda')).toHaveLength(conAyuda ? 1 : 0);
      expect(screen.queryByRole('button', { name: 'Cancelar pedido' })).not.toBeOnTheScreen();
      // Lo que ocurrió, cumplido, y al final el cancelado, con la hora de la plaza; nada pendiente (estados-E20).
      expect(screen.getByTestId('paso-confirmado')).toHaveAccessibleName('Confirmado, cumplido, 09:00');
      expect(screen.getByTestId('paso-cancelado')).toHaveAccessibleName('Cancelado, estado actual, 10:00');
      expect(screen.queryByTestId('paso-recolectado')).not.toBeOnTheScreen();
      expect(screen.queryByText('Pendiente')).not.toBeOnTheScreen();
    },
  );
});
