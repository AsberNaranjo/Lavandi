// Spec: openspec/changes/direcciones/specs/direcciones/spec.md, direcciones-E21, E22 y E23 (tarea 3.4). Las sugerencias
// mientras se escribe la calle, como en las apps de viajes y de mapas (C-292): con tres letras, la app pide al servidor
// sugerencias del territorio y las muestra en una lista bajo la calle; elegir una llena todos los campos y, al guardar,
// manda el lugar elegido para que el servidor use su punto. Si no hay servicio, o falla, la persona escribe como antes.
// Se abre la app real, con las rutas de movil/app/ (ADR-0017), y el servidor va simulado. renderRouter usa los relojes
// falsos de Jest: la espera entre teclas avanza solo cuando la prueba lo pide.
import path from 'node:path';

import { router } from 'expo-router';
import { act, fireEvent, renderRouter, screen, waitFor, within } from 'expo-router/testing-library';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

import { marcarBienvenidaVista } from '../../src/bienvenida/vista';
import { comprobarInstalacion } from '../../src/instalacion/marca';
import { elegirServicio, empezarPedido, vaciarPedidoEnCurso } from '../../src/pedido/pedidoEnCurso';
import { guardarToken } from '../../src/sesion/almacen';

jest.setTimeout(60_000);

const APP = path.resolve(__dirname, '..', '..', 'app');
const BASE = 'http://api.prueba.invalid/direcciones-calle';
const TOKEN = 'token-direcciones-calle';
const USUARIO = { id_publico: '01JD0000000000000000000000', correo: 'persona@ejemplo.com', rol: 'usuario' };
const UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

const TORREON = { codigo: '05035', nombre: 'Torreón', estado: { codigo: '05', nombre: 'Coahuila de Zaragoza' } };
const DURANGO = { codigo: '10005', nombre: 'Durango', estado: { codigo: '10', nombre: 'Durango' } };

const LAVANDERIA = {
  id_publico: '01jd00000000000000000000l1',
  nombre: 'Lavandería de prueba de la calle',
  servicios: [
    { codigo: 'estandar' as const, nombre: 'Lavado estándar', precio: '45.00', unidad: { codigo: 'kg', nombre: 'kilo' } },
  ],
};

const SUGERENCIAS = [
  { id_lugar: 'W1', principal: 'Avenida de prueba', secundario: 'Colonia de prueba, Torreón, 27000' },
  { id_lugar: 'W2', principal: 'Avenida de prueba', secundario: 'Torreón, 27010' },
];

const ELEGIDA = {
  calle: 'Avenida de prueba',
  numero_exterior: '123',
  colonia: 'Colonia de prueba',
  codigo_postal: '27000',
  municipio: TORREON,
  latitud: 25.5428,
  longitud: -103.4068,
  fuente: 'openstreetmap',
};

const almacen = SecureStore as unknown as { __vaciar(): void };
const direccionOriginal = process.env.EXPO_PUBLIC_API_URL;
const fetchOriginal = global.fetch;
let fetchFalso: jest.Mock;

function respuesta(status: number, cuerpo: unknown) {
  return { ok: status >= 200 && status < 300, status, json: async () => cuerpo };
}

interface Servidor {
  lista?: () => ReturnType<typeof respuesta>;
  elegida?: () => ReturnType<typeof respuesta>;
}

function servidor({
  lista = () => respuesta(200, { activo: true, fuente: 'openstreetmap', sugerencias: SUGERENCIAS }),
  elegida = () => respuesta(200, { sugerencia: ELEGIDA }),
}: Servidor = {}) {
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
    if (ruta.startsWith('/direcciones/sugerencias/elegida?')) {
      return elegida();
    }
    if (ruta.startsWith('/direcciones/sugerencias?')) {
      return lista();
    }
    if (ruta === '/direcciones' && opciones.method === 'POST') {
      return respuesta(201, {
        direccion: {
          id_publico: '01jd00000000000000000000d4',
          alias: null,
          es_favorita: false,
          calle: 'Avenida de prueba',
          numero_exterior: '123',
          numero_interior: null,
          colonia: 'Colonia de prueba',
          codigo_postal: '27000',
          municipio: 'Torreón',
          estado: 'Coahuila de Zaragoza',
          referencias: null,
          latitud: 25.5428,
          longitud: -103.4068,
        },
      });
    }
    throw new Error(`El servidor falso no esperaba ${opciones.method ?? 'GET'} ${ruta}`);
  });
}

// Las peticiones a una ruta, con sus parámetros.
function pedidas(ruta: string): Record<string, string>[] {
  return fetchFalso.mock.calls
    .map(([url]: [string]) => url.slice(BASE.length))
    .filter((pedida: string) => pedida.startsWith(`${ruta}?`))
    .map((pedida: string) => Object.fromEntries(new URLSearchParams(pedida.split('?')[1])));
}

function altas(): Record<string, unknown>[] {
  return fetchFalso.mock.calls
    .filter(([url, opciones]: [string, RequestInit | undefined]) => url === `${BASE}/direcciones` && opciones?.method === 'POST')
    .map(([, opciones]: [string, RequestInit]) => JSON.parse(String(opciones.body)));
}

async function abrirLaDireccionNueva() {
  jest.replaceProperty(Platform, 'OS', 'ios');
  await comprobarInstalacion();
  await marcarBienvenidaVista();
  await guardarToken(TOKEN);
  empezarPedido(LAVANDERIA);
  elegirServicio('estandar');
  await renderRouter(APP, { initialUrl: '/pedido/servicio' });
  await screen.findByRole('header', { name: '¿Qué servicio necesitas?' });
  await act(() => router.push('/pedido/direccion-nueva'));
  await screen.findByText('Nueva dirección');
}

async function escribir(etiqueta: string, texto: string) {
  await fireEvent.changeText(screen.getByLabelText(etiqueta), texto);
}

async function esperar(milisegundos: number) {
  await act(() => jest.advanceTimersByTimeAsync(milisegundos));
}

async function elegirLaPrimera() {
  const lista = await screen.findByTestId('sugerencias-de-la-calle');
  await fireEvent.press(within(lista).getByRole('button', { name: 'Avenida de prueba, Colonia de prueba, Torreón, 27000' }));
}

async function guardar() {
  await fireEvent.press(within(screen.getByTestId('acciones')).getByRole('button', { name: 'Guardar dirección' }));
}

const campo = (etiqueta: string) => screen.getByLabelText(etiqueta);
const municipio = () => screen.getByRole('button', { name: 'Municipio' });

beforeEach(() => {
  almacen.__vaciar();
  vaciarPedidoEnCurso();
  process.env.EXPO_PUBLIC_API_URL = BASE;
  fetchFalso = jest.fn();
  global.fetch = fetchFalso as unknown as typeof fetch;
  servidor();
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

describe('direcciones-E21: mientras escribe la calle, la lista de sugerencias del territorio', () => {
  test('direcciones-E21 — con tres letras, al dejar de escribir, la app pide sugerencias con la sesión de la dirección y la lavandería del pedido, y las muestra bajo la calle con su atribución', async () => {
    await abrirLaDireccionNueva();

    await escribir('Calle', 'Av');
    await esperar(1000);
    expect(pedidas('/direcciones/sugerencias')).toEqual([]);

    await escribir('Calle', 'Ave');
    await escribir('Calle', 'Aveni');
    await escribir('Calle', 'Avenida de pru');
    // Mientras escribe, todavía no.
    await esperar(200);
    expect(pedidas('/direcciones/sugerencias')).toEqual([]);

    const lista = await screen.findByTestId('sugerencias-de-la-calle', {}, { timeout: 3000 });
    expect(
      within(lista).getByRole('button', { name: 'Avenida de prueba, Colonia de prueba, Torreón, 27000' }),
    ).toBeOnTheScreen();
    expect(within(lista).getByRole('button', { name: 'Avenida de prueba, Torreón, 27010' })).toBeOnTheScreen();
    expect(within(lista).getByText('© colaboradores de OpenStreetMap')).toBeOnTheScreen();
    const [pedida] = pedidas('/direcciones/sugerencias');
    expect(pedidas('/direcciones/sugerencias')).toHaveLength(1);
    expect(pedida).toMatchObject({ texto: 'Avenida de pru', lavanderia: LAVANDERIA.id_publico });
    expect(pedida.sesion).toMatch(UUID_V4);
  });

  test('direcciones-E21 — con sugerencias de Google, la atribución es la de Google', async () => {
    servidor({ lista: () => respuesta(200, { activo: true, fuente: 'google', sugerencias: SUGERENCIAS }) });
    await abrirLaDireccionNueva();

    await escribir('Calle', 'Avenida');

    expect(await screen.findByText('Con la tecnología de Google', {}, { timeout: 3000 })).toBeOnTheScreen();
  });

  test('direcciones-E21 — al pasar a otro campo, la lista se esconde', async () => {
    await abrirLaDireccionNueva();
    await escribir('Calle', 'Avenida');
    await screen.findByTestId('sugerencias-de-la-calle', {}, { timeout: 3000 });

    await escribir('Número', '12');

    expect(screen.queryByTestId('sugerencias-de-la-calle')).not.toBeOnTheScreen();
  });
});

describe('direcciones-E22: elegir una sugerencia llena todo, y se guarda con su punto', () => {
  test('direcciones-E22 — elegir una sugerencia pide sus señas con la misma sesión y llena la calle, el número, la colonia, el código postal y el municipio, aunque ya hubiera algo escrito', async () => {
    await abrirLaDireccionNueva();
    await escribir('Número', '99');
    await escribir('Colonia', 'Colonia escrita');
    await escribir('Calle', 'Avenida de pru');

    await elegirLaPrimera();

    await waitFor(() => expect(campo('Número')).toHaveDisplayValue('123'));
    expect(campo('Calle')).toHaveDisplayValue('Avenida de prueba');
    expect(campo('Colonia')).toHaveDisplayValue('Colonia de prueba');
    expect(campo('Código postal (opcional)')).toHaveDisplayValue('27000');
    expect(municipio()).toHaveAccessibilityValue({ text: 'Torreón, Coahuila de Zaragoza' });
    expect(screen.getByText('Llenamos lo que encontramos; revísalo.')).toBeOnTheScreen();
    expect(screen.queryByTestId('sugerencias-de-la-calle')).not.toBeOnTheScreen();
    const [elegida] = pedidas('/direcciones/sugerencias/elegida');
    expect(elegida).toEqual({ id_lugar: 'W1', sesion: pedidas('/direcciones/sugerencias')[0].sesion });
  });

  test('direcciones-E22 — al guardar, viaja el lugar elegido con su sesión, aunque la persona corrija el número', async () => {
    await abrirLaDireccionNueva();
    await escribir('Calle', 'Avenida de pru');
    await elegirLaPrimera();
    await waitFor(() => expect(campo('Número')).toHaveDisplayValue('123'));

    await escribir('Número', '125');
    await guardar();

    await waitFor(() => expect(altas()).toHaveLength(1));
    expect(altas()[0]).toEqual({
      origen: 'escrita',
      calle: 'Avenida de prueba',
      numero_exterior: '125',
      codigo_postal: '27000',
      colonia: 'Colonia de prueba',
      municipio: '05035',
      es_favorita: false,
      lugar: { id_lugar: 'W1', sesion: pedidas('/direcciones/sugerencias/elegida')[0].sesion },
    });
  });

  test('direcciones-E22 — si la persona cambia la calle después de elegir, no viaja el lugar y el servidor geocodifica', async () => {
    await abrirLaDireccionNueva();
    await escribir('Calle', 'Avenida de pru');
    await elegirLaPrimera();
    await waitFor(() => expect(campo('Número')).toHaveDisplayValue('123'));

    await escribir('Calle', 'Avenida de prueba Norte');
    await guardar();

    await waitFor(() => expect(altas()).toHaveLength(1));
    expect(altas()[0]).not.toHaveProperty('lugar');
    expect(altas()[0]).toMatchObject({ calle: 'Avenida de prueba Norte' });
  });

  test('direcciones-E22 — después de elegir, las sugerencias que siga pidiendo usan otra sesión', async () => {
    await abrirLaDireccionNueva();
    await escribir('Calle', 'Avenida de pru');
    await elegirLaPrimera();
    await waitFor(() => expect(campo('Número')).toHaveDisplayValue('123'));

    await escribir('Calle', 'Calle nueva');
    await screen.findByTestId('sugerencias-de-la-calle', {}, { timeout: 3000 });

    const [primera, segunda] = pedidas('/direcciones/sugerencias');
    expect(segunda.sesion).toMatch(UUID_V4);
    expect(segunda.sesion).not.toBe(primera.sesion);
  });
});

describe('direcciones-E23: sin servicio, o si falla, la calle se escribe como antes', () => {
  test('direcciones-E23 — si el servidor dice que no hay servicio, la app deja de pedir sugerencias en esa dirección', async () => {
    servidor({ lista: () => respuesta(200, { activo: false, fuente: null, sugerencias: [] }) });
    await abrirLaDireccionNueva();

    await escribir('Calle', 'Avenida');
    await waitFor(() => expect(pedidas('/direcciones/sugerencias')).toHaveLength(1), { timeout: 3000 });
    await escribir('Calle', 'Avenida de prueba');
    await esperar(1000);

    expect(pedidas('/direcciones/sugerencias')).toHaveLength(1);
    expect(screen.queryByTestId('sugerencias-de-la-calle')).not.toBeOnTheScreen();
    expect(campo('Calle')).toHaveDisplayValue('Avenida de prueba');
  });

  test.each([
    ['el servidor falla', () => respuesta(500, { message: 'Error' })],
    ['pasó del límite', () => respuesta(429, { message: 'Demasiadas consultas. Espera un minuto y vuelve a intentarlo.' })],
  ])('direcciones-E23 — si %s, no hay lista ni aviso, y la dirección se guarda como se escribió', async (_caso, lista) => {
    servidor({ lista });
    await abrirLaDireccionNueva();

    await escribir('Calle', 'Avenida de prueba');
    await waitFor(() => expect(pedidas('/direcciones/sugerencias')).toHaveLength(1), { timeout: 3000 });
    await esperar(100);

    expect(screen.queryByTestId('sugerencias-de-la-calle')).not.toBeOnTheScreen();
    expect(screen.queryByRole('alert')).not.toBeOnTheScreen();
  });

  test('direcciones-E23 — si las señas de la elegida no llegan, la calle queda con su texto y no viaja el lugar', async () => {
    servidor({ elegida: () => respuesta(500, { message: 'Error' }) });
    await abrirLaDireccionNueva();
    await escribir('Calle', 'Avenida de pru');
    await escribir('Número', '45');
    await escribir('Calle', 'Avenida de pru');

    await elegirLaPrimera();
    await waitFor(() => expect(pedidas('/direcciones/sugerencias/elegida')).toHaveLength(1));
    await esperar(100);

    expect(campo('Calle')).toHaveDisplayValue('Avenida de prueba');
    expect(screen.queryByText('Llenamos lo que encontramos; revísalo.')).not.toBeOnTheScreen();
    await escribir('Colonia', 'Colonia escrita');
    await fireEvent.press(municipio());
    await fireEvent.press(
      within(await screen.findByTestId('hoja-municipio')).getByRole('radio', { name: 'Torreón, Coahuila de Zaragoza' }),
    );
    await guardar();
    await waitFor(() => expect(altas()).toHaveLength(1));
    expect(altas()[0]).not.toHaveProperty('lugar');
    expect(altas()[0]).toMatchObject({ calle: 'Avenida de prueba', numero_exterior: '45' });
  });
});
