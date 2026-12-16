// Spec: openspec/changes/resumen-y-confirmacion/specs/confirmacion/spec.md, confirmacion-E16 y E19 (tarea 3.6). En el
// paso del servicio, la persona dice qué lleva (C-298 y C-299, que revisan C-296): las prendas de la libreta del grupo
// del servicio y cuántas piezas, y los kilos aproximados de otras prendas. El desglose del precio estimado cambia con el
// servicio, las prendas y los kilos: los kilos teóricos más los de otras prendas por el precio por kilo, y las prendas
// por pieza por su precio; y dice cuándo se paga. Sin prendas ni kilos no se continúa.
//
// Se abre la app real, con las rutas de movil/app/ (ADR-0017), en iPhone y en Android, con el servidor simulado. La
// libreta, los precios y los límites son de prueba.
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
const BASE = 'http://api.prueba.invalid/prendas-del-pedido';
const TOKEN = 'token-prendas-del-pedido';
const USUARIO = { id_publico: '01JD0000000000000000000000', correo: 'persona@ejemplo.com', rol: 'usuario' };
const ID = '01jd00000000000000000000k1';
const PLATAFORMAS = ['ios', 'android'] as const;
type Plataforma = (typeof PLATAFORMAS)[number];

const KILO = { codigo: 'kg', nombre: 'kilo' };
const ESTANDAR = { codigo: 'estandar', nombre: 'Lavado estándar', precio: '45.00', unidad: KILO };
const PLANCHADO = { codigo: 'planchado', nombre: 'Lavado con planchado', precio: '60.00', unidad: KILO };
// El lavado en seco como lo registra la lavandería desde P8 c, por kilo; y como sería si DD-010 lo cobrara por pieza.
const SECO = { codigo: 'seco', nombre: 'Lavado en seco', precio: '30.00', unidad: KILO };
const SECO_POR_PIEZA = { ...SECO, precio: '1.00', unidad: { codigo: 'pieza', nombre: 'pieza' } };

const CAMISA = {
  id_publico: '01jd00000000000000000000r1',
  grupo: 'lavanderia',
  nombre: 'Camisa de prueba',
  variante: 'Manga larga',
  forma_cobro: 'kilo',
  peso_kg: '0.325',
  precio_pieza: null,
};
const COBERTOR = {
  id_publico: '01jd00000000000000000000r2',
  grupo: 'lavanderia',
  nombre: 'Cobertor de prueba',
  variante: '',
  forma_cobro: 'pieza',
  peso_kg: null,
  precio_pieza: '95.00',
};
const SACO = {
  id_publico: '01jd00000000000000000000r3',
  grupo: 'tintoreria',
  nombre: 'Saco de prueba',
  variante: 'Normal',
  forma_cobro: 'pieza',
  peso_kg: null,
  precio_pieza: '117.00',
};

function perfil(servicios: unknown[], montoMinimo: string | null = null) {
  return {
    id_publico: ID,
    nombre: 'Lavandería de prueba prendas',
    descripcion: null,
    fotos: [],
    servicios,
    kilos: { minimo: '1.00', maximo: '2.00', paso: '0.50' },
    monto_minimo: montoMinimo,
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

function servidor({
  servicios = [ESTANDAR, PLANCHADO],
  catalogo = respuesta(200, { prendas: [CAMISA, COBERTOR, SACO] }),
  montoMinimo = null as string | null,
} = {}) {
  fetchFalso.mockImplementation(async (url: string) => {
    const ruta = url.slice(BASE.length);
    if (ruta === '/cuenta') {
      return respuesta(200, { usuario: USUARIO });
    }
    if (ruta === `/lavanderias/${ID}`) {
      return respuesta(200, { lavanderia: perfil(servicios, montoMinimo) });
    }
    if (ruta === '/catalogos/prendas') {
      return catalogo;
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

async function elegir(servicio: RegExp) {
  await fireEvent.press(screen.getByRole('radio', { name: servicio }));
}

async function tocar(nombre: string, veces = 1) {
  for (let vez = 0; vez < veces; vez += 1) {
    await fireEvent.press(screen.getByRole('button', { name: nombre }));
  }
}

function desglose() {
  return within(screen.getByTestId('desglose-del-precio'));
}

beforeEach(() => {
  almacen.__vaciar();
  vaciarPedidoEnCurso();
  process.env.EXPO_PUBLIC_API_URL = BASE;
  process.env.EXPO_PUBLIC_NOMBRE_APP = 'Nombre de prueba prendas-del-pedido';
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

describe('confirmacion-E16: la persona dice qué lleva', () => {
  test.each(PLATAFORMAS)(
    'confirmacion-E16 — (%s) con el lavado estándar se ofrecen las prendas de lavandería y planchaduría, con su peso o su precio por pieza, y los kilos de otras prendas, que empiezan en ninguno',
    async (plataforma) => {
      await abrirElServicio(plataforma);
      expect(screen.getByText('Elige un servicio para ver sus prendas.')).toBeOnTheScreen();

      await elegir(/^Lavado estándar/);

      const lista = within(await screen.findByTestId('lista-de-prendas'));
      expect(await lista.findByText('Camisa de prueba · Manga larga')).toBeOnTheScreen();
      expect(lista.getByText('0.325 kg cada una · por kilo')).toBeOnTheScreen();
      expect(lista.getByText('Cobertor de prueba')).toBeOnTheScreen();
      expect(lista.getByText('$95.00 por pieza')).toBeOnTheScreen();
      expect(lista.queryByText(/Saco de prueba/)).not.toBeOnTheScreen();
      const kilos = within(screen.getByTestId('selector-de-kilos'));
      expect(kilos.getByText('Otras prendas (kilos aproximados)')).toBeOnTheScreen();
      expect(within(kilos.getByTestId('kilos-elegidos')).getByText('0 kg')).toBeOnTheScreen();
      expect(kilos.getByText('Ninguno, o de 1 kg a 2 kg.')).toBeOnTheScreen();
      // Sin nada todavía no hay precio que estimar, pero sí dice cuándo se paga.
      expect(screen.queryByTestId('renglon-precio-estimado')).not.toBeOnTheScreen();
      expect(screen.getByTestId('cuando-pagas')).toHaveTextContent(
        'Pagas ahora el precio estimado. Después, la lavandería acepta tu pedido y pasamos por tu ropa en el horario que elegiste. No incluye el envío.',
      );
    },
  );

  test.each(PLATAFORMAS)(
    'confirmacion-E19 — (%s) el desglose suma los kilos teóricos y los de otras prendas por el precio por kilo, y las piezas por su precio, y cambia con el servicio',
    async (plataforma) => {
      await abrirElServicio(plataforma);
      await elegir(/^Lavado estándar/);
      await screen.findByText('Camisa de prueba · Manga larga');

      await tocar('Agregar una pieza de Camisa de prueba · Manga larga', 3);
      // 3 × 0.325 = 0.975 kg, al centésimo 0.98 kg × $45.00 = $44.10.
      expect(desglose().getByText('0.98 kg × $45.00 el kilo')).toBeOnTheScreen();
      expect(within(screen.getByTestId('renglon-precio-estimado')).getByText('$44.10')).toBeOnTheScreen();

      await tocar('Agregar una pieza de Cobertor de prueba');
      expect(within(screen.getByTestId('desglose-por-pieza')).getByText('$95.00')).toBeOnTheScreen();
      expect(within(screen.getByTestId('renglon-precio-estimado')).getByText('$139.10')).toBeOnTheScreen();

      await tocar('Agregar 0.5 kg');
      // 0.975 + 1 = 1.975 kg, 1.98 kg × $45.00 = $89.10, más $95.00.
      expect(desglose().getByText('1.98 kg × $45.00 el kilo')).toBeOnTheScreen();
      expect(within(screen.getByTestId('renglon-precio-estimado')).getByText('$184.10')).toBeOnTheScreen();

      await elegir(/^Lavado con planchado/);
      // Las mismas prendas, al precio por kilo del planchado: 1.98 × $60.00 = $118.80, más $95.00.
      expect(desglose().getByText('1.98 kg × $60.00 el kilo')).toBeOnTheScreen();
      expect(within(screen.getByTestId('renglon-precio-estimado')).getByText('$213.80')).toBeOnTheScreen();
    },
  );

  test('confirmacion-E16 — las piezas van de 0 a lo más 99, y los kilos de otras prendas de ninguno al mínimo y hasta el máximo; los dos se anuncian como un valor que se ajusta', async () => {
    await abrirElServicio('android');
    await elegir(/^Lavado estándar/);
    await screen.findByText('Camisa de prueba · Manga larga');

    expect(screen.getByRole('button', { name: 'Quitar una pieza de Camisa de prueba · Manga larga' })).toBeDisabled();
    const piezas = screen.getByLabelText('Piezas de Camisa de prueba · Manga larga');
    expect(piezas).toHaveAccessibilityValue({ min: 0, max: 99, now: 0, text: '0' });
    await fireEvent(piezas, 'accessibilityAction', { nativeEvent: { actionName: 'increment' } });
    expect(screen.getByLabelText('Piezas de Camisa de prueba · Manga larga')).toHaveAccessibilityValue({ now: 1 });

    const kilos = within(screen.getByTestId('selector-de-kilos'));
    expect(kilos.getByRole('button', { name: 'Quitar 0.5 kg' })).toBeDisabled();
    await tocar('Agregar 0.5 kg');
    expect(within(kilos.getByTestId('kilos-elegidos')).getByText('1 kg')).toBeOnTheScreen();
    await tocar('Agregar 0.5 kg', 2);
    expect(within(kilos.getByTestId('kilos-elegidos')).getByText('2 kg')).toBeOnTheScreen();
    expect(kilos.getByRole('button', { name: 'Agregar 0.5 kg' })).toBeDisabled();
    await tocar('Quitar 0.5 kg', 3);
    expect(within(kilos.getByTestId('kilos-elegidos')).getByText('0 kg')).toBeOnTheScreen();
  });

  test.each(PLATAFORMAS)(
    'confirmacion-E16 — (%s) sin prendas ni kilos no se continúa y lo dice; con ellos, el pedido en curso guarda el servicio, las prendas y los kilos, y al regresar siguen ahí',
    async (plataforma) => {
      await abrirElServicio(plataforma);
      await elegir(/^Lavado estándar/);
      await screen.findByText('Camisa de prueba · Manga larga');

      await tocar('Continuar');
      expect(await screen.findByRole('alert')).toHaveTextContent('Agrega tus prendas o los kilos aproximados de otras prendas.');
      expect(screen).toHavePathname('/pedido/servicio');

      await tocar('Agregar una pieza de Camisa de prueba · Manga larga', 2);
      await tocar('Agregar una pieza de Cobertor de prueba');
      await tocar('Agregar 0.5 kg', 2);
      await tocar('Continuar');

      await waitFor(() => expect(screen).toHavePathname('/pedido/fecha-y-hora'));
      const pedido = leerPedidoEnCurso();
      expect(pedido?.servicio).toBe('estandar');
      expect(pedido?.kilos).toBe(1.5);
      expect(pedido?.prendas.map(({ prenda, piezas }) => [prenda.id_publico, piezas])).toEqual([
        [CAMISA.id_publico, 2],
        [COBERTOR.id_publico, 1],
      ]);

      await fireEvent.press(await screen.findByRole('button', { name: 'Atrás' }));
      await waitFor(() => expect(screen).toHavePathname('/pedido/servicio'));
      expect(await screen.findByLabelText('Piezas de Camisa de prueba · Manga larga')).toHaveAccessibilityValue({ now: 2 });
      expect(within(screen.getByTestId('kilos-elegidos')).getByText('1.5 kg')).toBeOnTheScreen();
    },
  );

  test('confirmacion-E16 — si la lista de prendas no llega, lo dice y se puede seguir con los kilos de otras prendas', async () => {
    servidor({ catalogo: respuesta(500, { message: 'Server Error' }) });
    await abrirElServicio('ios');
    await elegir(/^Lavado estándar/);

    expect(await screen.findByText('No pudimos cargar la lista de prendas. Puedes indicar los kilos aproximados.')).toBeOnTheScreen();
    await tocar('Agregar 0.5 kg');
    await tocar('Continuar');

    await waitFor(() => expect(screen).toHavePathname('/pedido/fecha-y-hora'));
    expect(leerPedidoEnCurso()?.kilos).toBe(1);
  });

  test.each(PLATAFORMAS)(
    'confirmacion-E19 — (%s) con el lavado en seco por kilo (P8 c) se ofrecen las prendas de tintorería, por pieza, y los kilos de otras prendas, al precio por kilo del seco (C-299)',
    async (plataforma) => {
      servidor({ servicios: [ESTANDAR, SECO] });
      await abrirElServicio(plataforma);

      await elegir(/^Lavado en seco/);

      const lista = within(await screen.findByTestId('lista-de-prendas'));
      expect(await lista.findByText('Saco de prueba · Normal')).toBeOnTheScreen();
      expect(lista.queryByText(/Camisa de prueba/)).not.toBeOnTheScreen();
      expect(screen.getByTestId('selector-de-kilos')).toBeOnTheScreen();

      await tocar('Agregar una pieza de Saco de prueba · Normal', 2);
      // De ninguno al mínimo, 1 kg.
      await tocar('Agregar 0.5 kg');
      // 2 × $117.00 = $234.00 por pieza, más 1 kg × $30.00 = $30.00.
      expect(desglose().getByText('1 kg × $30.00 el kilo')).toBeOnTheScreen();
      expect(within(screen.getByTestId('desglose-por-pieza')).getByText('$234.00')).toBeOnTheScreen();
      expect(within(screen.getByTestId('renglon-precio-estimado')).getByText('$264.00')).toBeOnTheScreen();

      await tocar('Continuar');
      await waitFor(() => expect(screen).toHavePathname('/pedido/fecha-y-hora'));
      const pedido = leerPedidoEnCurso();
      expect(pedido?.servicio).toBe('seco');
      expect(pedido?.kilos).toBe(1);
      expect(pedido?.prendas.map(({ prenda, piezas }) => [prenda.id_publico, piezas])).toEqual([[SACO.id_publico, 2]]);
    },
  );

  test('confirmacion-E19 — si el lavado en seco se cobrara por pieza (DD-010), se ofrecen las prendas de tintorería, por pieza, y no los kilos de otras prendas (C-299)', async () => {
    servidor({ servicios: [ESTANDAR, SECO_POR_PIEZA] });
    await abrirElServicio('android');

    await elegir(/^Lavado en seco/);

    const lista = within(await screen.findByTestId('lista-de-prendas'));
    expect(await lista.findByText('Saco de prueba · Normal')).toBeOnTheScreen();
    expect(lista.queryByText(/Camisa de prueba/)).not.toBeOnTheScreen();
    expect(screen.queryByTestId('selector-de-kilos')).not.toBeOnTheScreen();

    await tocar('Agregar una pieza de Saco de prueba · Normal', 2);
    expect(within(screen.getByTestId('renglon-precio-estimado')).getByText('$234.00')).toBeOnTheScreen();
    expect(screen.queryByTestId('desglose-por-kilo')).not.toBeOnTheScreen();
  });
  test.each(PLATAFORMAS)(
    'confirmacion-E20 — (%s) con un precio estimado debajo del monto mínimo, "Continuar" dice el mínimo y no avanza; con más prendas, sí',
    async (plataforma) => {
      servidor({ montoMinimo: '50.00' });
      await abrirElServicio(plataforma);
      await elegir(/^Lavado estándar/);
      await screen.findByText('Camisa de prueba · Manga larga');

      // 0.325 kg, al centésimo 0.33 kg × $45.00 = $14.85: debajo de $50.00.
      await tocar('Agregar una pieza de Camisa de prueba · Manga larga');
      await tocar('Continuar');
      expect(await screen.findByRole('alert')).toHaveTextContent('El pedido mínimo es de $50.00; agrega más prendas.');
      expect(screen).toHavePathname('/pedido/servicio');

      // Más $95.00 del cobertor: $109.85.
      await tocar('Agregar una pieza de Cobertor de prueba');
      await tocar('Continuar');
      await waitFor(() => expect(screen).toHavePathname('/pedido/fecha-y-hora'));
    },
  );
});
