// Spec: openspec/changes/direcciones/specs/direcciones/spec.md, direcciones-E25, E27 y E28 (tarea 6.2). Las señas del
// pin (C-291): al marcar la dirección nueva en el mapa, cuando el pin se asienta, la app pide al servidor las señas de
// ese punto y llena la calle, el número, la colonia, el código postal y el municipio que la persona no escribió; dice
// que lo llenó, con la atribución de los datos, y la persona lo corrige. Si el servidor no responde, no llena nada y no
// dice nada. Se abre la app real, con las rutas de movil/app/ (ADR-0017); el mapa, el permiso y el GPS son las
// simulaciones de __mocks__/, y el servidor va simulado.
import path from 'node:path';

import Constants from 'expo-constants';
import * as Location from 'expo-location';
import { router } from 'expo-router';
import { act, fireEvent, renderRouter, screen, waitFor, within } from 'expo-router/testing-library';
import * as SecureStore from 'expo-secure-store';
import { Linking, Platform } from 'react-native';

import { marcarBienvenidaVista } from '../../src/bienvenida/vista';
import { comprobarInstalacion } from '../../src/instalacion/marca';
import { elegirServicio, empezarPedido, vaciarPedidoEnCurso } from '../../src/pedido/pedidoEnCurso';
import { guardarToken } from '../../src/sesion/almacen';

// La primera pantalla tarda más mientras Jest prepara el entorno.
jest.setTimeout(60_000);

const APP = path.resolve(__dirname, '..', '..', 'app');
const BASE = 'http://api.prueba.invalid/direcciones-pin';
const TOKEN = 'token-direcciones-pin';
const USUARIO = { id_publico: '01JD0000000000000000000000', correo: 'persona@ejemplo.com', rol: 'usuario' };
const RUTA_DE_LA_SUGERENCIA = '/direcciones/sugerencia-del-pin'.replace('pin', 'punto');
// La app espera un segundo con el pin quieto: las esperas de estas pruebas le dan margen.
const ESPERA = { timeout: 4000 };

// Dónde está el teléfono, y a dónde mueve la persona el mapa.
const UBICACION = { latitude: 25.5428, longitude: -103.4068 };
const PUERTA = { latitude: 25.5603, longitude: -103.4235 };

const TORREON = { codigo: '05035', nombre: 'Torreón', estado: { codigo: '05', nombre: 'Coahuila de Zaragoza' } };
const DURANGO = { codigo: '10005', nombre: 'Durango', estado: { codigo: '10', nombre: 'Durango' } };

const LAVANDERIA = {
  id_publico: '01jd00000000000000000000l1',
  nombre: 'Lavandería de prueba del pin',
  servicios: [
    { codigo: 'estandar' as const, nombre: 'Lavado estándar', precio: '45.00', unidad: { codigo: 'kg', nombre: 'kilo' } },
  ],
};

type Sugerencia = Record<string, unknown>;

// Lo que el servidor dice del punto del teléfono y del de la puerta.
const DEL_TELEFONO: Sugerencia = {
  calle: 'Avenida de prueba',
  numero_exterior: '123',
  colonia: 'Colonia de prueba Torreón',
  codigo_postal: '27000',
  municipio: TORREON,
  latitud: null,
  longitud: null,
  fuente: 'openstreetmap',
};
const DE_LA_PUERTA: Sugerencia = {
  calle: 'Calle de la puerta',
  numero_exterior: null,
  colonia: 'Colonia de la puerta',
  codigo_postal: '27010',
  municipio: TORREON,
  latitud: null,
  longitud: null,
  fuente: 'openstreetmap',
};
const VACIA: Sugerencia = {
  calle: null,
  numero_exterior: null,
  colonia: null,
  codigo_postal: null,
  municipio: null,
  latitud: null,
  longitud: null,
  fuente: null,
};

// Las simulaciones de __mocks__/, la misma instancia que importa la app.
const almacen = SecureStore as unknown as { __vaciar(): void };
const gps = Location as unknown as typeof import('../../__mocks__/expo-location');
const configuracionDeLaApp = Constants.expoConfig as { extra?: Record<string, unknown> };

const direccionOriginal = process.env.EXPO_PUBLIC_API_URL;
const fetchOriginal = global.fetch;
let fetchFalso: jest.Mock;

function respuesta(status: number, cuerpo: unknown) {
  return { ok: status >= 200 && status < 300, status, json: async () => cuerpo };
}

// El servidor falso: la cuenta, la lista de municipios, las colonias, el alta y las señas del pin, que contesta según el
// punto que se le pide.
function servidor(alPedirLaSugerencia: (latitud: number) => ReturnType<typeof respuesta>) {
  fetchFalso.mockImplementation(async (url: string, opciones: RequestInit = {}) => {
    const ruta = url.slice(BASE.length);
    if (ruta === '/cuenta') {
      return respuesta(200, { usuario: USUARIO });
    }
    if (ruta === '/catalogos/municipios') {
      return respuesta(200, { municipios: [DURANGO, TORREON] });
    }
    if (ruta.startsWith('/codigos-postales/')) {
      return respuesta(200, { codigo_postal: ruta.split('/')[2], colonias: [] });
    }
    if (ruta.startsWith(`${RUTA_DE_LA_SUGERENCIA}?`)) {
      const latitud = Number(new URLSearchParams(ruta.split('?')[1]).get('latitud'));
      return alPedirLaSugerencia(latitud);
    }
    if (ruta === '/direcciones' && opciones.method === 'POST') {
      return respuesta(201, {
        direccion: {
          id_publico: '01jd00000000000000000000d4',
          alias: null,
          es_favorita: false,
          calle: null,
          numero_exterior: null,
          numero_interior: null,
          colonia: 'Colonia',
          codigo_postal: null,
          municipio: null,
          estado: null,
          referencias: null,
          latitud: 0,
          longitud: 0,
        },
      });
    }
    throw new Error(`El servidor falso no esperaba ${opciones.method ?? 'GET'} ${ruta}`);
  });
}

// Contesta las señas del teléfono y las de la puerta.
function servidorConSenas({ delTelefono = DEL_TELEFONO, deLaPuerta = DE_LA_PUERTA } = {}) {
  servidor((latitud) => respuesta(200, { sugerencia: latitud === PUERTA.latitude ? deLaPuerta : delTelefono }));
}

// Las peticiones de las señas del pin, con su punto.
function sugerenciasPedidas(): { latitud: number; longitud: number }[] {
  return fetchFalso.mock.calls
    .map(([url]: [string]) => url.slice(BASE.length))
    .filter((ruta: string) => ruta.startsWith(`${RUTA_DE_LA_SUGERENCIA}?`))
    .map((ruta: string) => {
      const parametros = new URLSearchParams(ruta.split('?')[1]);
      return { latitud: Number(parametros.get('latitud')), longitud: Number(parametros.get('longitud')) };
    });
}

function altas(): Record<string, unknown>[] {
  return fetchFalso.mock.calls
    .filter(([url, opciones]: [string, RequestInit | undefined]) => url === `${BASE}/direcciones` && opciones?.method === 'POST')
    .map(([, opciones]: [string, RequestInit]) => JSON.parse(String(opciones.body)));
}

async function abrirElMapa(plataforma: 'ios' | 'android', { conLlaveDeMapas = true } = {}) {
  jest.replaceProperty(Platform, 'OS', plataforma);
  configuracionDeLaApp.extra = { mapaDeGoogleEnAndroid: conLlaveDeMapas };
  await comprobarInstalacion();
  await marcarBienvenidaVista();
  await guardarToken(TOKEN);
  empezarPedido(LAVANDERIA);
  elegirServicio('estandar');
  await renderRouter(APP, { initialUrl: '/pedido/servicio' });
  await screen.findByRole('header', { name: '¿Qué servicio necesitas?' });
  await act(() => router.push('/pedido/direccion-nueva'));
  await screen.findByText('Nueva dirección');
  await fireEvent.press(screen.getByRole('tab', { name: 'En el mapa' }));
  await screen.findByTestId('mapa-para-marcar');
}

async function escribir(etiqueta: string, texto: string) {
  await fireEvent.changeText(screen.getByLabelText(etiqueta), texto);
}

async function moverElMapaA(punto: { latitude: number; longitude: number }) {
  await fireEvent(screen.getByTestId('mapa-para-marcar'), 'regionChangeComplete', {
    ...punto,
    latitudeDelta: 0.005,
    longitudeDelta: 0.005,
  });
}

function campo(etiqueta: string) {
  return screen.getByLabelText(etiqueta);
}

// renderRouter usa los relojes falsos de Jest: el tiempo avanza solo cuando la prueba lo pide.
async function esperar(milisegundos: number) {
  await act(() => jest.advanceTimersByTimeAsync(milisegundos));
}

const municipio = () => screen.getByRole('button', { name: 'Municipio (opcional)' });

beforeEach(() => {
  almacen.__vaciar();
  gps.__reiniciar();
  gps.__permiso(gps.PermissionStatus.GRANTED);
  gps.__ubicacion(UBICACION);
  vaciarPedidoEnCurso();
  process.env.EXPO_PUBLIC_API_URL = BASE;
  fetchFalso = jest.fn();
  global.fetch = fetchFalso as unknown as typeof fetch;
  servidorConSenas();
});

afterEach(() => {
  if (direccionOriginal === undefined) {
    delete process.env.EXPO_PUBLIC_API_URL;
  } else {
    process.env.EXPO_PUBLIC_API_URL = direccionOriginal;
  }
  delete configuracionDeLaApp.extra;
  global.fetch = fetchOriginal;
  jest.restoreAllMocks();
});

describe('direcciones-E25: el pin llena las señas que se pueden deducir del punto', () => {
  test.each([
    ['ios', true],
    ['android', true],
    ['android', false],
  ] as const)(
    'direcciones-E25 — (%s, llave de mapas: %s) al abrir el mapa, el pin pide las señas del punto y llena la calle, el número, la colonia, el código postal y el municipio, y lo dice con la atribución de OpenStreetMap',
    async (plataforma, conLlaveDeMapas) => {
      await abrirElMapa(plataforma, { conLlaveDeMapas });

      await waitFor(() => expect(campo('Calle (opcional)')).toHaveDisplayValue('Avenida de prueba'), ESPERA);
      expect(campo('Número (opcional)')).toHaveDisplayValue('123');
      expect(campo('Código postal (opcional)')).toHaveDisplayValue('27000');
      expect(campo('Colonia')).toHaveDisplayValue('Colonia de prueba Torreón');
      expect(municipio()).toHaveAccessibilityValue({ text: 'Torreón, Coahuila de Zaragoza' });
      // El número interior y las referencias no se sugieren.
      expect(campo('Número interior (opcional)')).toHaveDisplayValue('');
      expect(campo('Referencias (opcional)')).toHaveDisplayValue('');
      const aviso = screen.getByTestId('aviso-de-la-sugerencia');
      expect(within(aviso).getByText('Llenamos lo que encontramos; revísalo.')).toBeOnTheScreen();
      expect(
        within(aviso).getByRole('link', { name: 'Datos de la dirección: © colaboradores de OpenStreetMap' }),
      ).toBeOnTheScreen();
      expect(sugerenciasPedidas()).toEqual([{ latitud: UBICACION.latitude, longitud: UBICACION.longitude }]);
    },
  );

  test('direcciones-E25 — mientras se busca, lo dice', async () => {
    let contestar: (valor: ReturnType<typeof respuesta>) => void = () => undefined;
    fetchFalso.mockImplementation(async (url: string) => {
      const ruta = url.slice(BASE.length);
      if (ruta.startsWith(`${RUTA_DE_LA_SUGERENCIA}?`)) {
        return new Promise((resolver) => {
          contestar = resolver;
        });
      }
      if (ruta === '/cuenta') {
        return respuesta(200, { usuario: USUARIO });
      }
      return respuesta(200, { municipios: [TORREON] });
    });
    await abrirElMapa('ios');

    expect(await screen.findByText('Buscando la dirección del pin…', {}, ESPERA)).toBeOnTheScreen();
    await act(async () => contestar(respuesta(200, { sugerencia: DEL_TELEFONO })));

    await waitFor(() => expect(screen.queryByText('Buscando la dirección del pin…')).not.toBeOnTheScreen());
    expect(campo('Calle (opcional)')).toHaveDisplayValue('Avenida de prueba');
  });

  test('direcciones-E25 — mientras se arrastra el mapa no se consulta nada; el pin pide sus señas cuando lleva un segundo quieto, una vez por punto', async () => {
    await abrirElMapa('ios');
    await waitFor(() => expect(sugerenciasPedidas()).toHaveLength(1), ESPERA);

    await moverElMapaA({ latitude: 25.55, longitude: -103.41 });
    await moverElMapaA(PUERTA);
    // Al soltarlo, todavía no: espera a que el pin se asiente.
    expect(sugerenciasPedidas()).toHaveLength(1);

    await waitFor(() => expect(campo('Calle (opcional)')).toHaveDisplayValue('Calle de la puerta'), ESPERA);
    expect(sugerenciasPedidas()).toEqual([
      { latitud: UBICACION.latitude, longitud: UBICACION.longitude },
      { latitud: PUERTA.latitude, longitud: PUERTA.longitude },
    ]);

    // De vuelta al primer punto, o unos metros al lado, llena con lo que ya se sabía, sin otra consulta.
    await moverElMapaA({ latitude: UBICACION.latitude + 0.00001, longitude: UBICACION.longitude });
    await waitFor(() => expect(campo('Calle (opcional)')).toHaveDisplayValue('Avenida de prueba'), ESPERA);
    expect(sugerenciasPedidas()).toHaveLength(2);
  });

  test('direcciones-E25 — lo que llenó el pin se guarda con el punto del pin, y la persona lo puede corregir antes', async () => {
    await abrirElMapa('ios');
    await waitFor(() => expect(campo('Colonia')).toHaveDisplayValue('Colonia de prueba Torreón'), ESPERA);

    await escribir('Número (opcional)', '125');
    await fireEvent.press(within(screen.getByTestId('acciones')).getByRole('button', { name: 'Guardar dirección' }));

    await waitFor(() => expect(altas()).toHaveLength(1));
    expect(altas()[0]).toEqual({
      origen: 'mapa',
      latitud: UBICACION.latitude,
      longitud: UBICACION.longitude,
      calle: 'Avenida de prueba',
      numero_exterior: '125',
      codigo_postal: '27000',
      colonia: 'Colonia de prueba Torreón',
      municipio: '05035',
      es_favorita: false,
    });
  });

  test('direcciones-E25 — con datos de Google, la atribución es la de Google', async () => {
    servidorConSenas({ delTelefono: { ...DEL_TELEFONO, fuente: 'google' } });
    await abrirElMapa('ios');

    await waitFor(() => expect(screen.getByText('Datos de la dirección: Google Maps')).toBeOnTheScreen(), ESPERA);
    expect(screen.queryByRole('link', { name: /OpenStreetMap/ })).not.toBeOnTheScreen();
  });

  test('direcciones-E25 — tocar la atribución de OpenStreetMap abre su página de derechos en el navegador', async () => {
    const abrir = jest.spyOn(Linking, 'openURL').mockResolvedValue(undefined);
    await abrirElMapa('ios');

    await fireEvent.press(
      await screen.findByRole('link', { name: 'Datos de la dirección: © colaboradores de OpenStreetMap' }, ESPERA),
    );

    expect(abrir).toHaveBeenCalledWith('https://www.openstreetmap.org/copyright');
  });
});

describe('direcciones-E28: el pin manda, y lo que la persona corrige después se respeta hasta que lo mueva', () => {
  test('direcciones-E28 — lo escrito en "Escribirla" antes de pasar al mapa se reemplaza con la primera sugerencia del pin, también lo que la sugerencia trae vacío', async () => {
    servidorConSenas({ delTelefono: { ...DEL_TELEFONO, numero_exterior: null } });
    jest.replaceProperty(Platform, 'OS', 'ios');
    await comprobarInstalacion();
    await marcarBienvenidaVista();
    await guardarToken(TOKEN);
    empezarPedido(LAVANDERIA);
    await renderRouter(APP, { initialUrl: '/pedido/direccion-nueva' });
    await screen.findByText('Nueva dirección');
    await escribir('Calle', 'Calle escrita');
    await escribir('Número', '99');
    await escribir('Colonia', 'Colonia escrita');
    await escribir('Referencias (opcional)', 'Portón gris');

    await fireEvent.press(screen.getByRole('tab', { name: 'En el mapa' }));
    await screen.findByTestId('mapa-para-marcar');
    // Al pasar, todavía se ve lo escrito: el pin llena cuando se asienta.
    expect(campo('Calle (opcional)')).toHaveDisplayValue('Calle escrita');

    await waitFor(() => expect(campo('Calle (opcional)')).toHaveDisplayValue('Avenida de prueba'), ESPERA);
    expect(campo('Número (opcional)')).toHaveDisplayValue('');
    expect(campo('Colonia')).toHaveDisplayValue('Colonia de prueba Torreón');
    expect(municipio()).toHaveAccessibilityValue({ text: 'Torreón, Coahuila de Zaragoza' });
    // Las referencias no son parte de lo que sugiere el pin.
    expect(campo('Referencias (opcional)')).toHaveDisplayValue('Portón gris');
  });

  test('direcciones-E28 — lo que la persona escribe después de mover el pin, mientras llega su sugerencia, se queda; lo demás se llena', async () => {
    await abrirElMapa('ios');

    await escribir('Calle (opcional)', 'Mi calle');
    await escribir('Colonia', 'Mi colonia');

    await waitFor(() => expect(campo('Número (opcional)')).toHaveDisplayValue('123'), ESPERA);
    expect(campo('Calle (opcional)')).toHaveDisplayValue('Mi calle');
    expect(campo('Colonia')).toHaveDisplayValue('Mi colonia');
    expect(campo('Código postal (opcional)')).toHaveDisplayValue('27000');
  });

  test('direcciones-E28 — lo que la persona corrige o elige después de la sugerencia se respeta; al mover el pin, la sugerencia nueva llena todo otra vez', async () => {
    await abrirElMapa('ios');
    await waitFor(() => expect(campo('Calle (opcional)')).toHaveDisplayValue('Avenida de prueba'), ESPERA);

    // La persona corrige el número, borra la calle y elige otro municipio de la lista.
    await escribir('Número (opcional)', '125');
    await escribir('Calle (opcional)', '');
    await fireEvent.press(municipio());
    await fireEvent.press(
      within(await screen.findByTestId('hoja-municipio')).getByRole('radio', { name: 'Durango, Durango' }),
    );
    // Mientras no mueva el pin, nada lo cambia.
    await esperar(1500);
    expect(campo('Número (opcional)')).toHaveDisplayValue('125');
    expect(campo('Calle (opcional)')).toHaveDisplayValue('');
    expect(municipio()).toHaveAccessibilityValue({ text: 'Durango, Durango' });

    await moverElMapaA(PUERTA);

    await waitFor(() => expect(campo('Calle (opcional)')).toHaveDisplayValue('Calle de la puerta'), ESPERA);
    expect(campo('Número (opcional)')).toHaveDisplayValue('');
    expect(campo('Colonia')).toHaveDisplayValue('Colonia de la puerta');
    expect(campo('Código postal (opcional)')).toHaveDisplayValue('27010');
    expect(municipio()).toHaveAccessibilityValue({ text: 'Torreón, Coahuila de Zaragoza' });
  });

  test('direcciones-E28 — al volver al mapa desde "Escribirla", la sugerencia del pin vuelve a llenar, sin otra consulta', async () => {
    await abrirElMapa('ios');
    await waitFor(() => expect(campo('Calle (opcional)')).toHaveDisplayValue('Avenida de prueba'), ESPERA);

    await fireEvent.press(screen.getByRole('tab', { name: 'Escribirla' }));
    await escribir('Calle', 'Calle escrita');
    await fireEvent.press(screen.getByRole('tab', { name: 'En el mapa' }));

    await waitFor(() => expect(campo('Calle (opcional)')).toHaveDisplayValue('Avenida de prueba'), ESPERA);
    expect(sugerenciasPedidas()).toHaveLength(1);
  });
});

describe('direcciones-E27: si no hay sugerencia, la persona escribe como antes', () => {
  test.each([
    ['el servidor falla', () => respuesta(500, { message: 'Error' })],
    ['pasó del límite', () => respuesta(429, { message: 'Demasiadas consultas. Espera un minuto y vuelve a intentarlo.' })],
    ['la sugerencia viene vacía', () => respuesta(200, { sugerencia: VACIA })],
  ])('direcciones-E27 — si %s, no llena nada, no dice nada y la dirección se guarda con lo que escriba', async (_caso, contestar) => {
    servidor(contestar);
    await abrirElMapa('ios');
    await waitFor(() => expect(sugerenciasPedidas()).toHaveLength(1), ESPERA);
    await waitFor(() => expect(screen.queryByText('Buscando la dirección del pin…')).not.toBeOnTheScreen());

    expect(campo('Calle (opcional)')).toHaveDisplayValue('');
    expect(campo('Colonia')).toHaveDisplayValue('');
    expect(screen.queryByTestId('aviso-de-la-sugerencia')).not.toBeOnTheScreen();
    expect(screen.queryByRole('alert')).not.toBeOnTheScreen();

    await escribir('Colonia', 'Colonia escrita');
    await fireEvent.press(within(screen.getByTestId('acciones')).getByRole('button', { name: 'Guardar dirección' }));
    await waitFor(() => expect(altas()).toHaveLength(1));
    expect(altas()[0]).toMatchObject({ origen: 'mapa', colonia: 'Colonia escrita' });
  });

  test('direcciones-E27 — al escribir la dirección, sin mapa, no se piden las señas del pin', async () => {
    jest.replaceProperty(Platform, 'OS', 'ios');
    await comprobarInstalacion();
    await marcarBienvenidaVista();
    await guardarToken(TOKEN);
    empezarPedido(LAVANDERIA);
    await renderRouter(APP, { initialUrl: '/pedido/direccion-nueva' });
    await screen.findByText('Nueva dirección');

    await esperar(1500);

    expect(sugerenciasPedidas()).toEqual([]);
  });
});
