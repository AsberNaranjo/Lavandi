// Spec: openspec/changes/perfil-y-soporte/specs/perfil-usuario/spec.md, perfil-usuario-E07, E18 y E19 (tarea 3.2).
// "Métodos de pago" de "Mi perfil" (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #15; C-198; DD-055, lectura
// provisional de Claude, que sigue abierta; adenda del 2026-12-15 de ADR-0024): las tarjetas que la persona guardó en
// la pasarela, con su marca, sus últimos cuatro y su vencimiento; "Quitar", con confirmación; "Agregar tarjeta", que abre
// la página de la pasarela dentro de la app; y el aviso de que OXXO no se guarda.
//
// Que cada cuenta vea y quite solo sus tarjetas, y que el servidor se las pida a la pasarela, se prueba en el servidor
// (tareas 3.0 y 3.1, y el barrido contra fugas). Aquí el servidor va simulado: la prueba comprueba lo que hace la app con
// lo que le contesta. Se abre la app real, con las rutas de movil/app/ (ADR-0017), en iPhone y en Android. El diálogo
// real de cada sistema y la página de la pasarela se revisan en un teléfono real.
import path from 'node:path';

import { act, fireEvent, renderRouter, screen, waitFor, within } from 'expo-router/testing-library';
import * as SecureStore from 'expo-secure-store';
import * as WebBrowser from 'expo-web-browser';
import { Platform } from 'react-native';

import { marcarBienvenidaVista } from '../../src/bienvenida/vista';
import { comprobarInstalacion } from '../../src/instalacion/marca';
import { guardarToken } from '../../src/sesion/almacen';
import { DialogoDeLaApp, type BotonDelDialogo } from '../../src/piezas/dialogoDeLaApp';

// La primera pantalla tarda más mientras Jest prepara el entorno.
jest.setTimeout(60_000);

const APP = path.resolve(__dirname, '..', '..', 'app');
const BASE = 'http://api.prueba.invalid/perfil-metodos-de-pago';
const TOKEN = 'token-perfil-metodos-de-pago';
const USUARIO = { id_publico: '01JD0000000000000000000PM1', correo: 'persona@ejemplo.com', rol: 'usuario' };
const PLATAFORMAS = ['ios', 'android'] as const;
type Plataforma = (typeof PLATAFORMAS)[number];

const VISA = { id: 'pm_visa', marca: 'visa', ultimos_4: '4242', vence_mes: 12, vence_anio: 2034 };
const MASTERCARD = { id: 'pm_mastercard', marca: 'mastercard', ultimos_4: '4444', vence_mes: 3, vence_anio: 2029 };
const CHECKOUT = { url: 'https://pasarela.prueba.invalid/guardar-tarjeta', regreso: 'app.de.prueba://pago' };

// La simulación de __mocks__/, la misma instancia que importa la app.
const almacen = SecureStore as unknown as { __vaciar(): void };
const navegador = WebBrowser as unknown as {
  openAuthSessionAsync: jest.Mock;
  __reiniciar(): void;
  __alTerminarLaSesion(resultado: () => Promise<{ type: string; url?: string }>): void;
};

const direccionOriginal = process.env.EXPO_PUBLIC_API_URL;
const nombreOriginal = process.env.EXPO_PUBLIC_NOMBRE_APP;
const fetchOriginal = global.fetch;
let fetchFalso: jest.Mock;
let dialogo: jest.SpyInstance;
// Las tarjetas que tiene guardadas la pasarela del servidor falso.
let guardadas: (typeof VISA)[];

function respuesta(status: number, cuerpo?: unknown) {
  return { ok: status >= 200 && status < 300, status, json: async () => cuerpo };
}

// El servidor falso: da el perfil, las direcciones vacías y las tarjetas guardadas; quita una como la API (204, o 404 si
// ya no está) y da el checkout para agregar otra. Lo que se pase encima reemplaza su respuesta.
function servidor({
  lista,
  quitar,
  agregar,
}: {
  lista?: () => ReturnType<typeof respuesta>;
  quitar?: () => ReturnType<typeof respuesta>;
  agregar?: () => ReturnType<typeof respuesta>;
} = {}) {
  fetchFalso.mockImplementation(async (url: string, opciones: RequestInit = {}) => {
    const ruta = url.slice(BASE.length);
    const metodo = opciones.method ?? 'GET';
    if (ruta === '/cuenta' && metodo === 'GET') {
      return respuesta(200, { usuario: USUARIO });
    }
    if (ruta === '/perfil' && metodo === 'GET') {
      return respuesta(200, {
        perfil: { id_publico: USUARIO.id_publico, nombre: 'Nombre de prueba', correo: USUARIO.correo, foto: null },
      });
    }
    if ((ruta === '/direcciones/favoritas' || ruta === '/direcciones/usadas-antes') && metodo === 'GET') {
      return respuesta(200, { direcciones: [] });
    }
    if (ruta === '/perfil/tarjetas' && metodo === 'GET') {
      return lista ? lista() : respuesta(200, { tarjetas: guardadas });
    }
    if (ruta === '/perfil/tarjetas' && metodo === 'POST') {
      return agregar ? agregar() : respuesta(200, { checkout: CHECKOUT });
    }
    if (ruta.startsWith('/perfil/tarjetas/') && metodo === 'DELETE') {
      if (quitar) {
        return quitar();
      }
      const id = decodeURIComponent(ruta.slice('/perfil/tarjetas/'.length));
      if (!guardadas.some((tarjeta) => tarjeta.id === id)) {
        return respuesta(404, { message: 'No existe la tarjeta.' });
      }
      guardadas = guardadas.filter((tarjeta) => tarjeta.id !== id);
      return respuesta(204);
    }
    throw new Error(`El servidor falso no esperaba ${metodo} ${ruta}`);
  });
}

// Las peticiones a las tarjetas con ese método, por su ruta, con su sesión.
function peticiones(metodo: string): { ruta: string; autorizacion: string; cuerpo: unknown }[] {
  return fetchFalso.mock.calls
    .filter(
      ([url, opciones]: [string, RequestInit | undefined]) =>
        url.startsWith(`${BASE}/perfil/tarjetas`) && (opciones?.method ?? 'GET') === metodo,
    )
    .map(([url, opciones]: [string, RequestInit]) => ({
      ruta: url.slice(BASE.length),
      autorizacion: (opciones.headers as Record<string, string>).Authorization,
      cuerpo: opciones.body,
    }));
}

async function abrirElPerfil(plataforma: Plataforma) {
  jest.replaceProperty(Platform, 'OS', plataforma);
  await comprobarInstalacion();
  await marcarBienvenidaVista();
  await guardarToken(TOKEN);
  await renderRouter(APP, { initialUrl: '/perfil' });
  await screen.findByRole('header', { name: 'Mi perfil' });
  expect(await screen.findByRole('header', { name: 'Métodos de pago' })).toBeOnTheScreen();
  await waitFor(() => expect(screen.queryByText('Cargando tus tarjetas…')).not.toBeOnTheScreen());
}

function seccion() {
  return within(screen.getByTestId('metodos-de-pago'));
}

// Toca "Quitar" de esa tarjeta y devuelve los botones del diálogo de confirmación que abrió.
async function pedirQuitar(nombre: string): Promise<BotonDelDialogo[]> {
  await fireEvent.press(seccion().getByRole('button', { name: `Quitar ${nombre}` }));
  expect(dialogo).toHaveBeenCalledTimes(1);
  return dialogo.mock.calls[0][2] as BotonDelDialogo[];
}

async function tocar(botones: BotonDelDialogo[], texto: string) {
  const boton = botones.find((opcion) => opcion.text === texto);
  expect(boton).toBeDefined();
  await act(async () => {
    boton?.onPress?.();
  });
}

beforeEach(() => {
  almacen.__vaciar();
  navegador.__reiniciar();
  guardadas = [VISA, MASTERCARD];
  process.env.EXPO_PUBLIC_API_URL = BASE;
  process.env.EXPO_PUBLIC_NOMBRE_APP = 'Nombre de prueba perfil-metodos-de-pago';
  fetchFalso = jest.fn();
  global.fetch = fetchFalso as unknown as typeof fetch;
  dialogo = jest.spyOn(DialogoDeLaApp, 'alert').mockImplementation(() => {});
  dialogo.mockClear();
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

describe('perfil-usuario-E07: la sección "Métodos de pago" muestra las tarjetas guardadas', () => {
  test.each(PLATAFORMAS)(
    'perfil-usuario-E07 — (%s) muestra cada tarjeta con su marca, sus últimos cuatro y su vencimiento, pedidas con la sesión',
    async (plataforma) => {
      await abrirElPerfil(plataforma);

      const visa = within(screen.getByTestId('tarjeta-pm_visa'));
      expect(visa.getByText('Visa terminación 4242')).toBeOnTheScreen();
      expect(visa.getByText('Vence 12/34')).toBeOnTheScreen();
      const mastercard = within(screen.getByTestId('tarjeta-pm_mastercard'));
      expect(mastercard.getByText('Mastercard terminación 4444')).toBeOnTheScreen();
      expect(mastercard.getByText('Vence 03/29')).toBeOnTheScreen();
      expect(peticiones('GET')).toEqual([
        { ruta: '/perfil/tarjetas', autorizacion: `Bearer ${TOKEN}`, cuerpo: undefined },
      ]);
      expect(seccion().queryByTestId('sin-tarjetas')).not.toBeOnTheScreen();
    },
  );

  test.each(PLATAFORMAS)(
    'perfil-usuario-E07 — (%s) sin tarjetas guardadas, el estado vacío dice cómo guardar una, y la sección dice que OXXO no se guarda',
    async (plataforma) => {
      guardadas = [];
      await abrirElPerfil(plataforma);

      expect(
        seccion().getByText(
          'Todavía no tienes tarjetas guardadas. Puedes guardar una al pagar tu pedido o agregarla aquí.',
        ),
      ).toBeOnTheScreen();
      expect(
        seccion().getByText(
          'El pago en efectivo en OXXO no se guarda: cada pedido te da su propia referencia para pagar en la tienda.',
        ),
      ).toBeOnTheScreen();
      expect(seccion().getByRole('button', { name: 'Agregar tarjeta' })).toBeOnTheScreen();
      expect(seccion().queryByRole('button', { name: /^Quitar/ })).not.toBeOnTheScreen();
    },
  );

  test('perfil-usuario-E07 — si la lista no llega, lo dice y "Intentar de nuevo" la vuelve a pedir', async () => {
    servidor({ lista: () => respuesta(503, { message: 'El pago no está disponible por ahora.' }) });
    await abrirElPerfil('android');

    expect(await screen.findByTestId('metodos-de-pago-falla')).toBeOnTheScreen();

    servidor();
    await fireEvent.press(within(screen.getByTestId('metodos-de-pago-falla')).getByRole('button', { name: 'Intentar de nuevo' }));

    expect(await screen.findByText('Visa terminación 4242')).toBeOnTheScreen();
    expect(peticiones('GET')).toHaveLength(2);
  });
});

describe('perfil-usuario-E18: quitar una tarjeta guardada, con confirmación', () => {
  test.each(PLATAFORMAS)(
    'perfil-usuario-E18 — (%s) "Quitar" pide confirmación antes de quitar nada',
    async (plataforma) => {
      await abrirElPerfil(plataforma);

      const botones = await pedirQuitar('Visa terminación 4242');

      const [titulo, mensaje] = dialogo.mock.calls[0];
      expect(titulo).toBe('¿Quitar esta tarjeta?');
      expect(mensaje).toBe('Visa terminación 4242. Para volver a usarla tendrás que escribirla de nuevo al pagar.');
      expect(botones.map(({ text, style }) => ({ text, style }))).toEqual([
        { text: 'Cancelar', style: 'cancel' },
        { text: 'Quitar', style: 'destructive' },
      ]);
      expect(peticiones('DELETE')).toEqual([]);
    },
  );

  test.each(PLATAFORMAS)(
    'perfil-usuario-E18 — (%s) al confirmar, la quita con su sesión y la lista ya no la trae',
    async (plataforma) => {
      await abrirElPerfil(plataforma);

      await tocar(await pedirQuitar('Visa terminación 4242'), 'Quitar');

      expect(peticiones('DELETE')).toEqual([
        { ruta: '/perfil/tarjetas/pm_visa', autorizacion: `Bearer ${TOKEN}`, cuerpo: undefined },
      ]);
      await waitFor(() => expect(screen.queryByTestId('tarjeta-pm_visa')).not.toBeOnTheScreen());
      expect(screen.getByTestId('tarjeta-pm_mastercard')).toBeOnTheScreen();
      expect(seccion().getByText('Quitamos tu tarjeta.')).toBeOnTheScreen();
    },
  );

  test('perfil-usuario-E18 — "Cancelar" no quita nada', async () => {
    await abrirElPerfil('ios');

    await tocar(await pedirQuitar('Mastercard terminación 4444'), 'Cancelar');

    expect(peticiones('DELETE')).toEqual([]);
    expect(screen.getByTestId('tarjeta-pm_mastercard')).toBeOnTheScreen();
  });

  test('perfil-usuario-E18 — si la tarjeta ya no estaba (404), la quita de la lista igual', async () => {
    await abrirElPerfil('android');
    guardadas = [MASTERCARD];

    await tocar(await pedirQuitar('Visa terminación 4242'), 'Quitar');

    await waitFor(() => expect(screen.queryByTestId('tarjeta-pm_visa')).not.toBeOnTheScreen());
    expect(seccion().queryByText('Algo salió mal. Intenta de nuevo.')).not.toBeOnTheScreen();
  });

  test('perfil-usuario-E18 — si el servidor no la quita, lo dice con el mensaje general y la tarjeta sigue', async () => {
    servidor({ quitar: () => respuesta(503, { message: 'El pago no está disponible por ahora.' }) });
    await abrirElPerfil('android');

    await tocar(await pedirQuitar('Visa terminación 4242'), 'Quitar');

    await waitFor(() => expect(peticiones('DELETE')).toHaveLength(1));
    expect(await seccion().findByText('Algo salió mal. Intenta de nuevo.')).toBeOnTheScreen();
    expect(screen.getByTestId('tarjeta-pm_visa')).toBeOnTheScreen();
    expect(seccion().queryByText('Quitamos tu tarjeta.')).not.toBeOnTheScreen();
  });
});

describe('perfil-usuario-E19: agregar una tarjeta en la página de la pasarela', () => {
  test.each(PLATAFORMAS)(
    'perfil-usuario-E19 — (%s) "Agregar tarjeta" pide el checkout sin mandar datos de tarjeta, lo abre dentro de la app y al volver vuelve a pedir la lista',
    async (plataforma) => {
      guardadas = [];
      await abrirElPerfil(plataforma);
      // En la página de la pasarela, la persona guarda una tarjeta y vuelve.
      navegador.__alTerminarLaSesion(async () => {
        guardadas = [VISA];
        return { type: 'success', url: `${CHECKOUT.regreso}?resultado=exito&tarjeta=nueva` };
      });

      await fireEvent.press(seccion().getByRole('button', { name: 'Agregar tarjeta' }));

      expect(await screen.findByText('Visa terminación 4242')).toBeOnTheScreen();
      expect(peticiones('POST')).toEqual([
        { ruta: '/perfil/tarjetas', autorizacion: `Bearer ${TOKEN}`, cuerpo: undefined },
      ]);
      expect(navegador.openAuthSessionAsync).toHaveBeenCalledTimes(1);
      expect(navegador.openAuthSessionAsync.mock.calls[0].slice(0, 2)).toEqual([CHECKOUT.url, CHECKOUT.regreso]);
      expect(peticiones('GET')).toHaveLength(2);
    },
  );

  test('perfil-usuario-E19 — si el servidor no da el checkout, lo dice con el mensaje general y no abre nada', async () => {
    servidor({ agregar: () => respuesta(503, { message: 'El pago no está disponible por ahora.' }) });
    await abrirElPerfil('ios');

    await fireEvent.press(seccion().getByRole('button', { name: 'Agregar tarjeta' }));

    await waitFor(() => expect(peticiones('POST')).toHaveLength(1));
    expect(navegador.openAuthSessionAsync).not.toHaveBeenCalled();
    expect(await seccion().findByRole('alert')).toBeOnTheScreen();
  });
});
