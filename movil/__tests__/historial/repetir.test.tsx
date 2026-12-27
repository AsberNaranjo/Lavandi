// Spec: openspec/changes/historial-y-calificacion/specs/historial/spec.md, historial-E05 e historial-E19 a E23 (tarea
// 3.1). Repetir un pedido desde "Mis pedidos" (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #13, "opción de
// repetir pedido"): "Repetir pedido" en un pedido que ya terminó arma un pedido nuevo con la misma lavandería, el mismo
// servicio, las mismas prendas y piezas, los kilos de otras prendas y las mismas direcciones si siguen sirviendo, y
// sigue el recorrido normal: el servicio, una fecha y una hora nuevas, la dirección, el resumen con el precio de hoy y el
// pago. Lo que ya no se puede copiar se dice: la prenda que salió de la lista, el servicio que ya no se ofrece, la
// dirección que ya no sirve y la lavandería que ya no recibe pedidos.
//
// Qué se copia y desde qué estados es la lectura provisional de DD-107 (BR-25); la DD sigue abierta. Se abre la app
// real, con las rutas de movil/app/ (ADR-0017), en iPhone y en Android, con el servidor simulado con el contrato de
// servidor/app/Http/Controllers/Api/RepeticionesController.php. La lavandería, los precios y las prendas son de prueba.
import path from 'node:path';

import { fireEvent, renderRouter, screen, waitFor, within } from 'expo-router/testing-library';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

import type { Ventana } from '../../src/agenda/api';
import * as fechas from '../../src/agenda/fechas';
import { marcarBienvenidaVista } from '../../src/bienvenida/vista';
import type { Direccion } from '../../src/direcciones/api';
import { comprobarInstalacion } from '../../src/instalacion/marca';
import { leerPedidoEnCurso, vaciarPedidoEnCurso } from '../../src/pedido/pedidoEnCurso';
import { guardarToken } from '../../src/sesion/almacen';

// La primera pantalla tarda más mientras Jest prepara el entorno.
jest.setTimeout(60_000);

const APP = path.resolve(__dirname, '..', '..', 'app');
const BASE = 'http://api.prueba.invalid/historial-repetir';
const TOKEN = 'token-historial-repetir';
const USUARIO = { id_publico: '01JD0000000000000000000000', correo: 'persona@ejemplo.com', rol: 'usuario' };
const PLATAFORMAS = ['ios', 'android'] as const;
type Plataforma = (typeof PLATAFORMAS)[number];

const LAVANDERIA = { id_publico: '01jd00000000000000000000l1', nombre: 'Lavandería de prueba repetir' };
const KILO = { codigo: 'kg', nombre: 'kilo' };
// Los precios de hoy. El pedido anterior se pagó con otros, que la app nunca recibe: la repetición no trae precios.
const ESTANDAR = { codigo: 'estandar', nombre: 'Lavado estándar', precio: '50.00', unidad: KILO };
const PLANCHADO = { codigo: 'planchado', nombre: 'Lavado con planchado', precio: '60.00', unidad: KILO };

const CAMISA = {
  id_publico: '01jd00000000000000000000r1',
  grupo: 'lavanderia',
  nombre: 'Camisa de prueba',
  variante: 'Manga larga',
  forma_cobro: 'kilo',
  peso_kg: '0.325',
  precio_pieza: null,
};
// Con el precio de la libreta de hoy.
const COBERTOR = {
  id_publico: '01jd00000000000000000000r2',
  grupo: 'lavanderia',
  nombre: 'Cobertor de prueba',
  variante: '',
  forma_cobro: 'pieza',
  peso_kg: null,
  precio_pieza: '100.00',
};
const CATALOGO = [CAMISA, COBERTOR];

const CASA: Direccion = {
  id_publico: '01jd00000000000000000000c1',
  alias: 'Casa',
  es_favorita: true,
  calle: 'Calle de prueba',
  numero_exterior: '123',
  numero_interior: null,
  colonia: 'Colonia de prueba',
  codigo_postal: null,
  municipio: 'Municipio de prueba',
  estado: 'Estado de prueba',
  referencias: null,
  latitud: 24.0277,
  longitud: -104.6532,
};
const OFICINA: Direccion = { ...CASA, id_publico: '01jd00000000000000000000o1', alias: 'Oficina', calle: 'Avenida de prueba' };

const HOY = '2026-12-03';
function ventana(hora: number): Ventana {
  const dos = (numero: number) => String(numero).padStart(2, '0');
  return {
    inicio: `${HOY}T${dos(hora)}:00:00-06:00`,
    fin: `${HOY}T${dos(hora + 1)}:00:00-06:00`,
    fecha: HOY,
    hora_inicio: `${dos(hora)}:00`,
    hora_fin: `${dos(hora + 1)}:00`,
  };
}
const ONCE = ventana(11);
const DOCE = ventana(12);

const ENTREGADO = {
  id_publico: '01jd8x6m3v2c9q4w5e7r8t0ya2',
  folio: '3HT8W2QZ',
  fecha: '2026-11-06',
  lavanderia: LAVANDERIA,
  estado: { codigo: 'entregado', nombre: 'Entregado', visible_usuario: true },
  calificacion: { estrellas: 5, comentario: null },
  por_pagar: null,
  repartidor: null,
  se_puede_repetir: true,
};
const EN_CURSO = {
  ...ENTREGADO,
  id_publico: '01jd8x6m3v2c9q4w5e7r8t0ya1',
  folio: '7KQ2M9XA',
  estado: { codigo: 'en_proceso', nombre: 'En proceso', visible_usuario: true },
  calificacion: null,
  se_puede_repetir: false,
};

/** Lo que da GET /api/pedidos/{id_publico}/repeticion con todo válido, con lo que se pase encima. */
function repeticion(cambios: Record<string, unknown> = {}) {
  return {
    lavanderia: { ...LAVANDERIA, recibe_pedidos: true },
    servicio: { codigo: 'estandar', nombre: 'Lavado estándar', se_ofrece: true },
    kilos: '2.00',
    prendas: [
      { prenda: CAMISA, piezas: 4 },
      { prenda: COBERTOR, piezas: 1 },
    ],
    prendas_que_ya_no_estan: [],
    recogida: CASA,
    entrega: CASA,
    entrega_en_la_recogida: true,
    direcciones_que_ya_no_sirven: { recogida: null, entrega: null },
    ...cambios,
  };
}

const PERFIL = {
  ...LAVANDERIA,
  descripcion: null,
  fotos: [],
  servicios: [ESTANDAR, PLANCHADO],
  kilos: { minimo: '1.00', maximo: '5.00', paso: '0.50' },
  monto_minimo: null,
  calificacion_promedio: null,
  numero_de_calificaciones: 0,
  resenas: [],
};

const ID_DEL_NUEVO = '01jd00000000000000000000p9';

// La simulación de __mocks__/, la misma instancia que importa la app.
const almacen = SecureStore as unknown as { __vaciar(): void };

const direccionOriginal = process.env.EXPO_PUBLIC_API_URL;
const nombreOriginal = process.env.EXPO_PUBLIC_NOMBRE_APP;
const fetchOriginal = global.fetch;
let fetchFalso: jest.Mock;

function respuesta(status: number, cuerpo?: unknown) {
  return { ok: status >= 200 && status < 300, status, json: async () => cuerpo };
}
type Respuesta = ReturnType<typeof respuesta>;

// Lo que contesta la repetición; por omisión, todo válido.
let contestarLaRepeticion: () => Respuesta;

// El servidor falso: la lista, la repetición, el perfil y el catálogo de hoy, y los pasos del pedido nuevo.
function servidor() {
  fetchFalso.mockImplementation(async (url: string, opciones: RequestInit = {}) => {
    const [ruta] = url.slice(BASE.length).split('?');
    const metodo = opciones.method ?? 'GET';
    const cabeceras = (opciones.headers ?? {}) as Record<string, string>;
    if (cabeceras.Authorization !== `Bearer ${TOKEN}`) {
      return respuesta(401, { message: 'Unauthenticated.' });
    }
    if (ruta === '/cuenta') {
      return respuesta(200, { usuario: USUARIO });
    }
    if (ruta === '/lavanderias/cercanas') {
      return respuesta(200, { lavanderias: [] });
    }
    if (ruta === '/pedidos' && metodo === 'GET') {
      return respuesta(200, { pedidos: [EN_CURSO, ENTREGADO] });
    }
    if (ruta === `/pedidos/${ENTREGADO.id_publico}/repeticion`) {
      return contestarLaRepeticion();
    }
    if (ruta === `/lavanderias/${LAVANDERIA.id_publico}`) {
      return respuesta(200, { lavanderia: PERFIL });
    }
    if (ruta === '/catalogos/prendas') {
      return respuesta(200, { prendas: CATALOGO });
    }
    if (ruta === `/lavanderias/${LAVANDERIA.id_publico}/ventanas`) {
      return respuesta(200, {
        fecha: HOY,
        zona_horaria: 'America/Mexico_City',
        primer_dia: HOY,
        ultimo_dia: '2026-12-05',
        dia_sin_servicio: false,
        ventanas: [ONCE, DOCE],
      });
    }
    if (ruta === '/direcciones/favoritas') {
      return respuesta(200, { direcciones: [CASA, OFICINA] });
    }
    if (ruta === '/direcciones/usadas-antes') {
      return respuesta(200, { direcciones: [] });
    }
    if (ruta === '/direcciones/recogida-y-entrega' && metodo === 'POST') {
      const { recogida, entrega } = JSON.parse(String(opciones.body));
      const buscar = (id: string) => [CASA, OFICINA].find((direccion) => direccion.id_publico === id);
      return respuesta(200, { recogida: buscar(recogida), entrega: buscar(entrega ?? recogida) });
    }
    if (ruta === '/pedidos' && metodo === 'POST') {
      return respuesta(201, { pedido: pedidoNuevo() });
    }
    if (ruta === `/pedidos/${ID_DEL_NUEVO}`) {
      return respuesta(200, { pedido: pedidoNuevo() });
    }
    throw new Error(`El servidor falso no esperaba ${metodo} ${ruta}`);
  });
}

// El pedido nuevo como lo crea el servidor, con los precios de hoy: 3.30 kg × $50.00 + $100.00.
function pedidoNuevo() {
  const { id_publico: _id, es_favorita: _favorita, ...copia } = CASA;
  return {
    id_publico: ID_DEL_NUEVO,
    folio: null,
    confirmado_en: null,
    cancelado_en: null,
    estado: { codigo: 'por_pagar', nombre: 'Por pagar', visible_usuario: false },
    seguimiento: [],
    lavanderia: LAVANDERIA,
    servicios: [
      {
        codigo: 'estandar',
        nombre: 'Lavado estándar',
        unidad: KILO,
        precio_unitario: '50.00',
        cantidad_estimada: '3.30',
        cantidad_otras_prendas: '2.00',
        monto_estimado: '165.00',
      },
    ],
    prendas: [],
    zona_horaria: 'America/Mexico_City',
    ventana: DOCE,
    recogida: copia,
    entrega: copia,
    monto_estimado: '265.00',
    envio: null,
    cancelacion: null,
    reembolso: null,
    rechazo: null,
    por_pagar: { monto: '265.00', se_puede: true, motivo: null },
  };
}

/** Las peticiones de la app, como "MÉTODO /ruta". */
function peticiones(): string[] {
  return fetchFalso.mock.calls.map(
    ([url, opciones]: [string, RequestInit | undefined]) => `${opciones?.method ?? 'GET'} ${url.slice(BASE.length)}`,
  );
}

function cuerpoDe(ruta: string): Record<string, unknown> {
  const llamada = fetchFalso.mock.calls.find(
    ([url, opciones]: [string, RequestInit | undefined]) => url === `${BASE}${ruta}` && opciones?.method === 'POST',
  );
  return JSON.parse(String(llamada?.[1].body));
}

async function abrirMisPedidos(plataforma: Plataforma) {
  jest.replaceProperty(Platform, 'OS', plataforma);
  jest.spyOn(fechas, 'fechaDelTelefono').mockReturnValue(HOY);
  await comprobarInstalacion();
  await marcarBienvenidaVista();
  await guardarToken(TOKEN);
  await renderRouter(APP, { initialUrl: '/pedidos' });
  await screen.findByTestId(`pedido-${ENTREGADO.id_publico}`);
}

// En "Mis pedidos", la persona toca "Repetir pedido" en el pedido entregado.
async function repetirElEntregado() {
  await fireEvent.press(
    within(screen.getByTestId(`repetir-${ENTREGADO.id_publico}`)).getByRole('button', { name: 'Repetir el pedido 3HT8W2QZ' }),
  );
}

async function repetirHastaElServicio(plataforma: Plataforma) {
  await abrirMisPedidos(plataforma);
  await repetirElEntregado();
  await waitFor(() => expect(screen).toHavePathname('/pedido/servicio'));
  await screen.findByRole('header', { name: '¿Qué servicio necesitas?' });
}

function acciones() {
  return within(screen.getByTestId('acciones'));
}

async function continuar() {
  await fireEvent.press(acciones().getByRole('button', { name: 'Continuar' }));
}

// Del servicio a la dirección, eligiendo la ventana de las 12.
async function delServicioALaDireccion() {
  await continuar();
  await waitFor(() => expect(screen).toHavePathname('/pedido/fecha-y-hora'));
  await fireEvent.press(await screen.findByRole('radio', { name: '12:00 – 13:00' }));
  await continuar();
  await waitFor(() => expect(screen).toHavePathname('/pedido/direccion'));
}

function avisos() {
  return within(screen.getByTestId('avisos-de-la-repeticion'));
}

beforeEach(() => {
  almacen.__vaciar();
  vaciarPedidoEnCurso();
  process.env.EXPO_PUBLIC_API_URL = BASE;
  process.env.EXPO_PUBLIC_NOMBRE_APP = 'Nombre de prueba historial-repetir';
  fetchFalso = jest.fn();
  global.fetch = fetchFalso as unknown as typeof fetch;
  contestarLaRepeticion = () => respuesta(200, { repeticion: repeticion() });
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

describe('historial-E05: el usuario repite un pedido entregado', () => {
  test.each(PLATAFORMAS)(
    'historial-E05 — (%s) con todo válido, el pedido nuevo lleva la misma lavandería, el servicio, las prendas, los kilos y la dirección; la persona elige una hora nueva y llega al resumen y al pago',
    async (plataforma) => {
      await repetirHastaElServicio(plataforma);

      // Arriba dice qué pedido se repite; el servicio viene elegido, con lo que lleva y el precio de hoy.
      expect(avisos().getByText(/^Repetimos tu pedido 3HT8W2QZ\./)).toBeOnTheScreen();
      expect(screen.getByRole('radio', { name: /^Lavado estándar/ })).toBeChecked();
      expect(screen.getByLabelText('Piezas de Camisa de prueba · Manga larga')).toHaveAccessibilityValue({ now: 4 });
      expect(screen.getByLabelText('Piezas de Cobertor de prueba')).toHaveAccessibilityValue({ now: 1 });
      expect(within(screen.getByTestId('kilos-elegidos')).getByText('2 kg')).toBeOnTheScreen();
      // 4 × 0.325 kg + 2 kg = 3.3 kg × $50.00 + $100.00.
      expect(acciones().getByTestId('linea-de-lo-que-llevas')).toHaveTextContent('5 prendas · 3.3 kg · $265.00');

      // La fecha y la hora son nuevas: ninguna viene elegida.
      await continuar();
      await waitFor(() => expect(screen).toHavePathname('/pedido/fecha-y-hora'));
      expect(await screen.findByRole('radio', { name: '11:00 – 12:00' })).not.toBeChecked();
      expect(screen.getByRole('radio', { name: '12:00 – 13:00' })).not.toBeChecked();
      await fireEvent.press(screen.getByRole('radio', { name: '12:00 – 13:00' }));
      await continuar();

      // La dirección de antes viene elegida, y se vuelve a mandar al servidor.
      await waitFor(() => expect(screen).toHavePathname('/pedido/direccion'));
      expect(await screen.findByRole('radio', { name: /^Casa,/ })).toBeChecked();
      expect(screen.getByRole('switch', { name: 'Entregar en la misma dirección' })).toBeOnTheScreen();
      expect(screen.queryByTestId('avisos-de-la-repeticion')).not.toBeOnTheScreen();
      await continuar();

      // El resumen, con el precio de hoy, y el pago normal.
      await screen.findByRole('header', { name: 'Revisa tu pedido' });
      expect(within(screen.getByTestId('renglon-precio-estimado')).getByText('$265.00')).toBeOnTheScreen();
      await fireEvent.press(acciones().getByRole('button', { name: 'Confirmar y pagar' }));
      await waitFor(() => expect(screen).toHavePathname(`/pedido/pago/${ID_DEL_NUEVO}`));
      expect(cuerpoDe('/pedidos')).toEqual({
        lavanderia: LAVANDERIA.id_publico,
        servicio: 'estandar',
        prendas: [
          { prenda: CAMISA.id_publico, piezas: 4 },
          { prenda: COBERTOR.id_publico, piezas: 1 },
        ],
        kilos: 2,
        ventana: { inicio: DOCE.inicio, fin: DOCE.fin },
        recogida: CASA.id_publico,
        entrega: null,
        // La clave de envío del resumen (confirmacion-E21), otra que la del pedido que se repite.
        clave_de_envio: expect.any(String),
      });
      expect(peticiones()).toContain('POST /direcciones/recogida-y-entrega');
    },
  );

  test('historial-E05 — solo se ofrece "Repetir pedido" en el pedido que el servidor deja repetir: no en el que sigue en curso', async () => {
    await abrirMisPedidos('android');

    expect(screen.getByTestId(`repetir-${ENTREGADO.id_publico}`)).toBeOnTheScreen();
    expect(screen.queryByTestId(`repetir-${EN_CURSO.id_publico}`)).not.toBeOnTheScreen();
    // Repetir no crea nada hasta el resumen.
    await repetirElEntregado();
    await waitFor(() => expect(screen).toHavePathname('/pedido/servicio'));
    expect(peticiones().filter((peticion) => peticion.startsWith('POST'))).toEqual([]);
  });

  test('historial-E05 — con la entrega en otra dirección, las dos vienen elegidas y el interruptor apagado', async () => {
    contestarLaRepeticion = () =>
      respuesta(200, { repeticion: repeticion({ entrega: OFICINA, entrega_en_la_recogida: false }) });
    await repetirHastaElServicio('ios');
    await delServicioALaDireccion();

    expect(screen.getByRole('switch', { name: 'Entregar en la misma dirección' })).not.toBeChecked();
    expect(within(screen.getByTestId('direcciones-de-recogida')).getByRole('radio', { name: /^Casa,/ })).toBeChecked();
    expect(within(screen.getByTestId('direcciones-de-entrega')).getByRole('radio', { name: /^Oficina,/ })).toBeChecked();
  });
});

describe('historial-E19: lo que ya no se ofrece se avisa y no se copia', () => {
  test.each(PLATAFORMAS)(
    'historial-E19 — (%s) una prenda que salió de la lista se avisa y se omite; las demás se copian',
    async (plataforma) => {
      contestarLaRepeticion = () =>
        respuesta(200, {
          repeticion: repeticion({
            prendas: [{ prenda: CAMISA, piezas: 4 }],
            prendas_que_ya_no_estan: [{ nombre: 'Saco de prueba', variante: 'Normal', piezas: 2 }],
          }),
        });

      await repetirHastaElServicio(plataforma);

      expect(
        avisos().getByText('Ya no está en la lista de prendas y no la agregamos: Saco de prueba · Normal (2).'),
      ).toBeOnTheScreen();
      expect(acciones().getByTestId('linea-de-lo-que-llevas')).toHaveTextContent('4 prendas · 3.3 kg · $165.00');
      expect(leerPedidoEnCurso()?.prendas).toEqual([{ prenda: CAMISA, piezas: 4 }]);
    },
  );

  test('historial-E19 — si la lavandería ya no ofrece el servicio, se dice, no viene elegido y la persona elige otro', async () => {
    contestarLaRepeticion = () =>
      respuesta(200, { repeticion: repeticion({ servicio: { codigo: 'seco', nombre: 'Lavado en seco', se_ofrece: false } }) });

    await repetirHastaElServicio('android');

    expect(avisos().getByText('Lavandería de prueba repetir ya no ofrece Lavado en seco. Elige otro servicio.')).toBeOnTheScreen();
    expect(screen.getByRole('radio', { name: /^Lavado estándar/ })).not.toBeChecked();
    expect(acciones().getByRole('button', { name: 'Continuar' })).toBeDisabled();

    // Con otro servicio del mismo grupo, las prendas y los kilos de antes siguen ahí.
    await fireEvent.press(screen.getByRole('radio', { name: /^Lavado con planchado/ }));
    // 3.3 kg × $60.00 + $100.00.
    expect(acciones().getByTestId('linea-de-lo-que-llevas')).toHaveTextContent('5 prendas · 3.3 kg · $298.00');
  });
});

describe('historial-E20: una dirección que ya no sirve se pide de nuevo', () => {
  test.each(PLATAFORMAS)(
    'historial-E20 — (%s) la dirección fuera de la zona de la lavandería no viene elegida: se dice por qué, una sola vez, y se ofrece buscar otra lavandería',
    async (plataforma) => {
      contestarLaRepeticion = () =>
        respuesta(200, {
          repeticion: repeticion({
            recogida: null,
            entrega: null,
            direcciones_que_ya_no_sirven: {
              recogida: 'fuera_de_la_zona_de_servicio',
              entrega: 'fuera_de_la_zona_de_servicio',
            },
          }),
        });
      await repetirHastaElServicio(plataforma);
      await delServicioALaDireccion();

      expect(
        avisos().getByText(
          'La dirección de recogida de tu pedido anterior ya no está en la zona de servicio de esta lavandería. Elige otra, o busca otra lavandería.',
        ),
      ).toBeOnTheScreen();
      expect(avisos().queryByText(/^La dirección de entrega/)).not.toBeOnTheScreen();
      expect(await screen.findByRole('radio', { name: /^Casa,/ })).not.toBeChecked();
      expect(screen.getByRole('radio', { name: /^Oficina,/ })).not.toBeChecked();

      await fireEvent.press(avisos().getByRole('link', { name: 'Buscar otra lavandería' }));
      await waitFor(() => expect(screen).toHavePathname('/inicio'));
    },
  );

  test('historial-E20 — la entrega aparte que ya no sirve se pide aparte: el interruptor apagado y la recogida elegida', async () => {
    contestarLaRepeticion = () =>
      respuesta(200, {
        repeticion: repeticion({
          entrega: null,
          entrega_en_la_recogida: false,
          direcciones_que_ya_no_sirven: { recogida: null, entrega: 'direccion_borrada' },
        }),
      });
    await repetirHastaElServicio('ios');
    await delServicioALaDireccion();

    expect(
      avisos().getByText('La dirección de entrega de tu pedido anterior ya no está entre tus direcciones. Elige otra, o busca otra lavandería.'),
    ).toBeOnTheScreen();
    expect(screen.getByRole('switch', { name: 'Entregar en la misma dirección' })).not.toBeChecked();
    expect(within(screen.getByTestId('direcciones-de-recogida')).getByRole('radio', { name: /^Casa,/ })).toBeChecked();

    // Al elegir otra entrega y seguir, el servidor la acepta y el aviso se va.
    await fireEvent.press(within(screen.getByTestId('direcciones-de-entrega')).getByRole('radio', { name: /^Oficina,/ }));
    await continuar();
    await screen.findByRole('header', { name: 'Revisa tu pedido' });
    expect(cuerpoDe('/direcciones/recogida-y-entrega')).toEqual({
      lavanderia: LAVANDERIA.id_publico,
      recogida: CASA.id_publico,
      entrega: OFICINA.id_publico,
    });
  });
});

describe('historial-E21: la lavandería que ya no recibe pedidos', () => {
  test.each(PLATAFORMAS)(
    'historial-E21 — (%s) si la lavandería ya no recibe pedidos, se dice, no empieza ningún pedido y se ofrece elegir otra',
    async (plataforma) => {
      contestarLaRepeticion = () =>
        respuesta(200, { repeticion: repeticion({ lavanderia: { ...LAVANDERIA, recibe_pedidos: false } }) });
      await abrirMisPedidos(plataforma);
      await repetirElEntregado();

      expect(
        await screen.findByText('Lavandería de prueba repetir ya no recibe pedidos. Elige otra lavandería para tu pedido.'),
      ).toBeOnTheScreen();
      expect(leerPedidoEnCurso()).toBeNull();
      // Ni pide el perfil de una lavandería que ya no recibe pedidos.
      expect(peticiones()).not.toContain(`GET /lavanderias/${LAVANDERIA.id_publico}`);

      await fireEvent.press(acciones().getByRole('button', { name: 'Elegir otra lavandería' }));
      await waitFor(() => expect(screen).toHavePathname('/inicio'));
    },
  );
});

describe('historial-E22: el precio es el de hoy', () => {
  test('historial-E22 — el precio sale del perfil y del catálogo de hoy: la app no lee el pedido anterior ni manda montos', async () => {
    await repetirHastaElServicio('android');

    // $50.00 el kilo y $100.00 el cobertor: los de hoy.
    expect(within(screen.getByTestId('desglose-del-precio')).getByText('$165.00')).toBeOnTheScreen();
    expect(acciones().getByTestId('linea-de-lo-que-llevas')).toHaveTextContent(/· \$265\.00$/);
    // Nunca pidió el pedido anterior, que tiene sus precios de entonces.
    expect(peticiones()).not.toContain(`GET /pedidos/${ENTREGADO.id_publico}`);
    expect(leerPedidoEnCurso()?.lavanderia.servicios).toEqual([ESTANDAR, PLANCHADO]);
  });
});

describe('historial-E23: solo se repite el pedido que ya terminó', () => {
  test('historial-E23 — un pedido que todavía no termina: la app dice el mensaje del servidor y no empieza nada', async () => {
    const mensaje = 'Este pedido todavía no termina: se repite cuando se entrega, se cancela o lo rechaza la lavandería.';
    contestarLaRepeticion = () => respuesta(409, { message: mensaje, motivo: 'pedido_sin_terminar' });
    await abrirMisPedidos('ios');
    await repetirElEntregado();

    expect(await screen.findByText(mensaje)).toBeOnTheScreen();
    expect(leerPedidoEnCurso()).toBeNull();
  });

  test('historial-E23 — un pedido que no existe o es de otra cuenta: "No encontramos este pedido."', async () => {
    contestarLaRepeticion = () => respuesta(404, { message: 'No existe el pedido.' });
    await abrirMisPedidos('android');
    await repetirElEntregado();

    expect(await screen.findByText('No encontramos este pedido.')).toBeOnTheScreen();
    expect(leerPedidoEnCurso()).toBeNull();
  });

  test('historial-E23 — si el servidor falla, el mensaje general con "Intentar de nuevo", que vuelve a pedirlo', async () => {
    let veces = 0;
    contestarLaRepeticion = () => {
      veces += 1;
      return veces === 1 ? respuesta(500, { message: 'Server Error' }) : respuesta(200, { repeticion: repeticion() });
    };
    await abrirMisPedidos('ios');
    await repetirElEntregado();

    await fireEvent.press(await screen.findByRole('button', { name: 'Intentar de nuevo' }));
    await waitFor(() => expect(screen).toHavePathname('/pedido/servicio'));
    expect(veces).toBe(2);
  });
});
