// Spec: openspec/changes/resumen-y-confirmacion/specs/confirmacion/spec.md, confirmacion-E16 (tarea 3.4). En el paso
// del servicio, la persona dice cuántos kilos calcula que lleva (C-296): el selector va del mínimo al máximo en el paso
// que da el servidor en el perfil de la lavandería, y debajo el precio estimado, kilos por el precio por kilo del
// servicio elegido, cambia con el servicio y con los kilos. La ayuda dice cómo calcularlos con una báscula, sin suponer
// cuánto pesa cada prenda, y que el precio estimado no incluye el envío. "Continuar" guarda los kilos en el pedido en
// curso, que el resumen muestra y manda al servidor.
//
// Se abre la app real, con las rutas de movil/app/ (ADR-0017), en iPhone y en Android, con el servidor simulado. Los
// precios y los límites son de prueba.
import path from 'node:path';

import { fireEvent, renderRouter, screen, waitFor, within } from 'expo-router/testing-library';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

import { marcarBienvenidaVista } from '../../src/bienvenida/vista';
import { comprobarInstalacion } from '../../src/instalacion/marca';
import { leerPedidoEnCurso, vaciarPedidoEnCurso } from '../../src/pedido/pedidoEnCurso';
import { guardarToken } from '../../src/sesion/almacen';

// La primera pantalla tarda más mientras Jest prepara el entorno.
jest.setTimeout(60_000);

const APP = path.resolve(__dirname, '..', '..', 'app');
const BASE = 'http://api.prueba.invalid/selector-de-kilos';
const TOKEN = 'token-selector-de-kilos';
const USUARIO = { id_publico: '01JD0000000000000000000000', correo: 'persona@ejemplo.com', rol: 'usuario' };
const ID = '01jd00000000000000000000k1';
const PLATAFORMAS = ['ios', 'android'] as const;
type Plataforma = (typeof PLATAFORMAS)[number];

const ESTANDAR = { codigo: 'estandar', nombre: 'Lavado estándar', precio: '45.00', unidad: { codigo: 'kg', nombre: 'kilo' } };
const PLANCHADO = {
  codigo: 'planchado',
  nombre: 'Lavado con planchado',
  precio: '60.00',
  unidad: { codigo: 'kg', nombre: 'kilo' },
};

function perfil(kilos: unknown) {
  return {
    id_publico: ID,
    nombre: 'Lavandería de prueba kilos',
    descripcion: null,
    fotos: [],
    servicios: [ESTANDAR, PLANCHADO],
    ...(kilos === undefined ? {} : { kilos }),
    calificacion_promedio: null,
    numero_de_calificaciones: 0,
    resenas: [],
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

function servidor(kilos: unknown = { minimo: '1.00', maximo: '50.00', paso: '0.50' }) {
  fetchFalso.mockImplementation(async (url: string) => {
    const ruta = url.slice(BASE.length);
    if (ruta === '/cuenta') {
      return respuesta(200, { usuario: USUARIO });
    }
    if (ruta === `/lavanderias/${ID}`) {
      return respuesta(200, { lavanderia: perfil(kilos) });
    }
    if (ruta.startsWith(`/lavanderias/${ID}/ventanas?fecha=`)) {
      const fecha = ruta.split('fecha=')[1];
      return respuesta(200, {
        fecha,
        zona_horaria: 'America/Mexico_City',
        primer_dia: fecha,
        ultimo_dia: fecha,
        dia_sin_servicio: false,
        ventanas: [],
      });
    }
    throw new Error(`El servidor falso no esperaba ${ruta}`);
  });
}

async function abrirElServicio(plataforma: Plataforma) {
  jest.replaceProperty(Platform, 'OS', plataforma);
  await comprobarInstalacion();
  await marcarBienvenidaVista();
  await guardarToken(TOKEN);
  await renderRouter(APP, { initialUrl: `/lavanderias/${ID}` });
  await fireEvent.press(await screen.findByRole('button', { name: 'Pedir aquí' }));
  await screen.findByRole('header', { name: '¿Qué servicio necesitas?' });
}

function selector() {
  return within(screen.getByTestId('selector-de-kilos'));
}

function kilosALaVista() {
  return selector().getByTestId('kilos-elegidos');
}

function precioEstimado() {
  return within(selector().getByTestId('precio-estimado'));
}

async function tocar(nombre: string, veces = 1) {
  for (let vez = 0; vez < veces; vez += 1) {
    await fireEvent.press(selector().getByRole('button', { name: nombre }));
  }
}

beforeEach(() => {
  almacen.__vaciar();
  vaciarPedidoEnCurso();
  process.env.EXPO_PUBLIC_API_URL = BASE;
  process.env.EXPO_PUBLIC_NOMBRE_APP = 'Nombre de prueba selector-de-kilos';
  fetchFalso = jest.fn();
  global.fetch = fetchFalso as unknown as typeof fetch;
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

describe('confirmacion-E16: la persona dice cuántos kilos calcula y ve el precio estimado', () => {
  test.each(PLATAFORMAS)(
    'confirmacion-E16 — (%s) el paso del servicio pregunta cuántos kilos calcula, empieza en el mínimo, dice los límites, la ayuda para calcularlos y que el estimado no incluye el envío',
    async (plataforma) => {
      await abrirElServicio(plataforma);

      expect(selector().getByText('¿Cuántos kilos calculas que llevas?')).toBeOnTheScreen();
      expect(within(kilosALaVista()).getByText('1 kg')).toBeOnTheScreen();
      expect(selector().getByText('Puedes elegir de 1 kg a 50 kg.')).toBeOnTheScreen();
      expect(
        selector().getByText(
          'Para calcularlos, pésate en una báscula con tu ropa en la bolsa y después sin ella: la diferencia son los kilos que llevas.',
        ),
      ).toBeOnTheScreen();
      expect(
        selector().getByText('El precio estimado es por los kilos que indicas y no incluye el envío.'),
      ).toBeOnTheScreen();
      // Sin servicio elegido no hay precio por kilo con que estimar: no se inventa una cifra.
      expect(precioEstimado().getByText('Elige un servicio')).toBeOnTheScreen();
      expect(precioEstimado().queryByText(/\$/)).not.toBeOnTheScreen();
      // No hay lista de prendas: el contrato cobra por kilo (C-296).
      expect(screen.queryByText(/prenda/i)).not.toBeOnTheScreen();
    },
  );

  test.each(PLATAFORMAS)(
    'confirmacion-E16 — (%s) el precio estimado es kilos por el precio por kilo del servicio, y cambia al cambiar los kilos o el servicio',
    async (plataforma) => {
      await abrirElServicio(plataforma);

      await fireEvent.press(screen.getByRole('radio', { name: /^Lavado estándar/ }));
      expect(precioEstimado().getByText('$45.00')).toBeOnTheScreen();

      await tocar('Agregar 0.5 kg', 3);
      expect(within(kilosALaVista()).getByText('2.5 kg')).toBeOnTheScreen();
      expect(precioEstimado().getByText('$112.50')).toBeOnTheScreen();

      await fireEvent.press(screen.getByRole('radio', { name: /^Lavado con planchado/ }));
      expect(precioEstimado().getByText('$150.00')).toBeOnTheScreen();

      await tocar('Quitar 0.5 kg');
      expect(within(kilosALaVista()).getByText('2 kg')).toBeOnTheScreen();
      expect(precioEstimado().getByText('$120.00')).toBeOnTheScreen();
    },
  );

  test('confirmacion-E16 — en el mínimo no se puede quitar y en el máximo no se puede agregar: los kilos no salen de los límites del servidor', async () => {
    servidor({ minimo: '2.00', maximo: '3.00', paso: '0.50' });
    await abrirElServicio('ios');

    expect(within(kilosALaVista()).getByText('2 kg')).toBeOnTheScreen();
    expect(selector().getByRole('button', { name: 'Quitar 0.5 kg' })).toBeDisabled();

    await tocar('Agregar 0.5 kg', 2);
    expect(within(kilosALaVista()).getByText('3 kg')).toBeOnTheScreen();
    expect(selector().getByRole('button', { name: 'Agregar 0.5 kg' })).toBeDisabled();
    await tocar('Agregar 0.5 kg');
    expect(within(kilosALaVista()).getByText('3 kg')).toBeOnTheScreen();
    expect(selector().getByRole('button', { name: 'Quitar 0.5 kg' })).toBeEnabled();
  });

  test('confirmacion-E16 — el lector de pantalla lee los kilos como un valor que se ajusta, con su texto y su rango en pasos enteros, y los sube o los baja con sus gestos', async () => {
    await abrirElServicio('android');

    // De 1 a 50 kilos de medio en medio son 98 pasos; Android lee el rango en enteros.
    const valor = kilosALaVista();
    expect(valor).toHaveAccessibilityValue({ min: 0, max: 98, now: 0, text: '1 kg' });
    expect(valor.props.accessibilityRole).toBe('adjustable');

    await fireEvent(valor, 'accessibilityAction', { nativeEvent: { actionName: 'increment' } });
    expect(kilosALaVista()).toHaveAccessibilityValue({ now: 1, text: '1.5 kg' });

    await fireEvent(kilosALaVista(), 'accessibilityAction', { nativeEvent: { actionName: 'decrement' } });
    await fireEvent(kilosALaVista(), 'accessibilityAction', { nativeEvent: { actionName: 'decrement' } });
    expect(kilosALaVista()).toHaveAccessibilityValue({ now: 0, text: '1 kg' });
  });

  test.each(PLATAFORMAS)(
    'confirmacion-E16 — (%s) al continuar, el pedido en curso guarda el servicio con sus kilos; al regresar, siguen elegidos',
    async (plataforma) => {
      await abrirElServicio(plataforma);
      await fireEvent.press(screen.getByRole('radio', { name: /^Lavado estándar/ }));
      await tocar('Agregar 0.5 kg', 9);

      await fireEvent.press(within(screen.getByTestId('acciones')).getByRole('button', { name: 'Continuar' }));

      await waitFor(() => expect(screen).toHavePathname('/pedido/fecha-y-hora'));
      expect(leerPedidoEnCurso()?.servicio).toBe('estandar');
      expect(leerPedidoEnCurso()?.kilos).toBe(5.5);
      // Lo que sale al servidor en este paso es solo la consulta de las ventanas: ni kilos ni montos.
      for (const [url, opciones] of fetchFalso.mock.calls as [string, RequestInit | undefined][]) {
        expect(opciones?.body).toBeUndefined();
        expect(url.slice(BASE.length)).not.toMatch(/kilos|monto/);
      }

      await fireEvent.press(await screen.findByRole('button', { name: 'Atrás' }));
      await waitFor(() => expect(screen).toHavePathname('/pedido/servicio'));
      expect(within(await screen.findByTestId('kilos-elegidos')).getByText('5.5 kg')).toBeOnTheScreen();
      expect(precioEstimado().getByText('$247.50')).toBeOnTheScreen();
    },
  );

  test.each([
    ['no los trae', undefined],
    ['los trae vacíos', null],
    ['trae unos que no sirven', { minimo: '5.00', maximo: '1.00', paso: '0.50' }],
  ])(
    'confirmacion-E16 — si el perfil %s, el selector usa los de omisión del servidor: de 1 a 50 kilos, de medio en medio',
    async (_caso, kilos) => {
      servidor(kilos);
      await abrirElServicio('ios');

      expect(within(kilosALaVista()).getByText('1 kg')).toBeOnTheScreen();
      expect(selector().getByText('Puedes elegir de 1 kg a 50 kg.')).toBeOnTheScreen();
      await tocar('Agregar 0.5 kg');
      expect(within(kilosALaVista()).getByText('1.5 kg')).toBeOnTheScreen();
    },
  );
});
