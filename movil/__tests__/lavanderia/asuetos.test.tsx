// Spec: openspec/changes/agenda-de-recoleccion/specs/agenda/spec.md, agenda-E14 a agenda-E16 y agenda-E21 (tarea 4.3).
// Un día de asueto, cada lavandería aparece cerrada por omisión y decide con anticipación si abre (C-310;
// NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo B #6: "Edición de información de la lavandería y ventanas de
// disponibilidad"). La lavandería abre sus días de asueto desde su perfil y horarios, ve los de hoy en adelante, cada uno
// con su fecha, su nombre y si abre (GET /api/socio/lavanderias/{id}/asuetos), y abre o cierra cada uno
// (PUT …/asuetos/{fecha} con abre). El contrato es el del comentario de
// servidor/app/Http/Controllers/Api/AsuetosDeLaLavanderiaController.php; las reglas las prueba el servidor
// (servidor/tests/Feature/Agenda/DiasDeAsuetoTest.php): aquí, el servidor simulado (__tests__/apoyo/lavanderia.ts) y
// cada prueba pone la respuesta que necesita.
import { fireEvent, screen, waitFor, within } from 'expo-router/testing-library';

import { MENSAJES } from '../../src/acceso/mensajes';
import {
  abrirLaAppConSesion,
  ANCHO_DE_TABLETA,
  LAVANDERIA_DEL_SOCIO,
  PLATAFORMAS,
  ponerElAnchoDeLaPantalla,
  respuesta,
  RUTA_DE_LOS_PEDIDOS,
  TOKEN,
  usarElServidorDeLaLavanderia,
  type Plataforma,
} from '../apoyo/lavanderia';

// La primera pantalla tarda más mientras Jest prepara el entorno.
jest.setTimeout(60_000);

const servidor = usarElServidorDeLaLavanderia('asuetos');

const RUTA_DE_LOS_ASUETOS = '/lavanderia/asuetos';
const API_DE_LOS_ASUETOS = `/socio/lavanderias/${LAVANDERIA_DEL_SOCIO.id_publico}/asuetos`;
const NAVIDAD = 'Abrir el viernes 25 de diciembre de 2026, Navidad';

/** Abre los pedidos, de ahí su perfil y horarios, y de ahí sus días de asueto. */
async function abrirLosAsuetos(plataforma: Plataforma = 'android') {
  await abrirLaAppConSesion(plataforma, RUTA_DE_LOS_PEDIDOS);
  await screen.findByRole('header', { name: 'Pedidos activos' });
  await fireEvent.press(screen.getByRole('link', { name: 'Perfil y horarios' }));
  await screen.findByRole('header', { name: 'Perfil y horarios' });
  await fireEvent.press(await screen.findByRole('link', { name: 'Días de asueto' }));
  await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LOS_ASUETOS));
  await screen.findByRole('header', { name: 'Días de asueto' });
}

/** El renglón de ese día. */
function dia(fecha: string) {
  return within(screen.getByTestId(`asueto-${fecha}`));
}

async function cambiar(nombre: string, valor: boolean) {
  await fireEvent(screen.getByRole('switch', { name: nombre }), 'valueChange', valor);
}

/** Lo que la app mandó para abrir o cerrar un día. */
function decisiones() {
  return servidor()
    .envios()
    .filter(({ ruta }) => ruta.startsWith(`${API_DE_LOS_ASUETOS}/`))
    .map(({ metodo, ruta, cuerpo }) => ({ metodo, ruta, cuerpo }));
}

describe('agenda-E14: la lavandería ve sus próximos días de asueto', () => {
  test.each(PLATAFORMAS)(
    'agenda-E14 — (%s) desde su perfil abre sus días de asueto y ve cada uno con su fecha, su nombre y que está cerrada',
    async (plataforma) => {
      await abrirLosAsuetos(plataforma);

      await screen.findByTestId('asueto-2026-12-25');
      expect(
        screen.getByText(
          'Los días de descanso obligatorio por ley, tu lavandería aparece cerrada. Si decides abrir uno, ese día ofreces tus horarios de siempre.',
        ),
      ).toBeOnTheScreen();
      expect(dia('2026-12-25').getByText('Viernes 25 de diciembre de 2026')).toBeOnTheScreen();
      expect(dia('2026-12-25').getByText('Navidad')).toBeOnTheScreen();
      expect(dia('2026-12-25').getByText('Cerrada: nadie puede agendar ese día.')).toBeOnTheScreen();
      expect(screen.getByRole('switch', { name: NAVIDAD })).not.toBeChecked();
      expect(dia('2027-01-01').getByText('Viernes 1 de enero de 2027')).toBeOnTheScreen();
      expect(dia('2027-01-01').getByText('Año Nuevo')).toBeOnTheScreen();
      expect(dia('2027-02-01').getByText('Lunes 1 de febrero de 2027')).toBeOnTheScreen();
      expect(dia('2027-02-01').getByText('Día de la Constitución')).toBeOnTheScreen();
    },
  );

  test('agenda-E14 — los pide al servidor con la sesión, de la lavandería de la cuenta', async () => {
    await abrirLosAsuetos();
    await screen.findByTestId('asueto-2026-12-25');

    const lecturas = servidor()
      .peticiones()
      .filter(({ metodo, ruta }) => metodo === 'GET' && ruta === API_DE_LOS_ASUETOS);
    expect(lecturas).toHaveLength(1);
    expect(lecturas[0].autorizacion).toBe(`Bearer ${TOKEN}`);
  });

  test('agenda-E14 — un día que ya decidió abrir sale abierto', async () => {
    servidor().asuetos[0].abre = true;
    await abrirLosAsuetos();
    await screen.findByTestId('asueto-2026-12-25');

    expect(screen.getByRole('switch', { name: NAVIDAD })).toBeChecked();
    expect(dia('2026-12-25').getByText('Abierta: ofreces tus horarios de siempre.')).toBeOnTheScreen();
  });

  test('agenda-E14 — sin días de asueto en el próximo año, lo dice', async () => {
    servidor().asuetos = [];
    await abrirLosAsuetos();

    expect(await screen.findByText('No hay días de asueto en el próximo año.')).toBeOnTheScreen();
  });

  test('agenda-E14 — si la lista no llega, sin conexión, lo dice con el mensaje de la app', async () => {
    servidor().interceptar = ({ metodo, ruta }) =>
      metodo === 'GET' && ruta === API_DE_LOS_ASUETOS ? Promise.reject(new TypeError('Network request failed')) : undefined;
    await abrirLosAsuetos();

    expect(await screen.findByText(MENSAJES.sinConexion)).toBeOnTheScreen();
    expect(screen.queryByRole('switch')).not.toBeOnTheScreen();
  });
});

describe('agenda-E15: la lavandería decide abrir un día de asueto', () => {
  test.each(PLATAFORMAS)(
    'agenda-E15 — (%s) al encender el día lo manda con abre en true y el día queda abierto',
    async (plataforma) => {
      await abrirLosAsuetos(plataforma);
      await screen.findByTestId('asueto-2026-12-25');

      await cambiar(NAVIDAD, true);

      await waitFor(() =>
        expect(dia('2026-12-25').getByText('Abierta: ofreces tus horarios de siempre.')).toBeOnTheScreen(),
      );
      expect(screen.getByRole('switch', { name: NAVIDAD })).toBeChecked();
      expect(decisiones()).toEqual([
        { metodo: 'PUT', ruta: `${API_DE_LOS_ASUETOS}/2026-12-25`, cuerpo: { abre: true } },
      ]);
      expect(servidor().asuetos[0].abre).toBe(true);
      // Los demás días siguen como estaban.
      expect(dia('2027-01-01').getByText('Cerrada: nadie puede agendar ese día.')).toBeOnTheScreen();
    },
  );

  test('agenda-E15 — mientras se manda, el interruptor se bloquea y un segundo cambio no manda otra vez', async () => {
    let soltar: (valor: unknown) => void = () => {};
    servidor().interceptar = ({ metodo }) =>
      metodo === 'PUT'
        ? new Promise((resolver) => {
            soltar = resolver;
          })
        : undefined;
    await abrirLosAsuetos();
    await screen.findByTestId('asueto-2026-12-25');

    await cambiar(NAVIDAD, true);
    await waitFor(() => expect(screen.getByRole('switch', { name: NAVIDAD })).toBeDisabled());
    await cambiar(NAVIDAD, false);

    expect(decisiones()).toHaveLength(1);
    soltar(respuesta(200, { asueto: { fecha: '2026-12-25', nombre: 'Navidad', abre: true } }));
    await waitFor(() => expect(screen.getByRole('switch', { name: NAVIDAD })).toBeEnabled());
    expect(screen.getByRole('switch', { name: NAVIDAD })).toBeChecked();
  });

  test('agenda-E15 — si el servidor no lo deja (422), dice por qué junto al día y lo deja cerrado', async () => {
    servidor().interceptar = ({ metodo }) =>
      metodo === 'PUT'
        ? respuesta(422, { message: 'Ese día ya pasó.', errors: { fecha: ['Ese día ya pasó.'] } })
        : undefined;
    await abrirLosAsuetos();
    await screen.findByTestId('asueto-2026-12-25');

    await cambiar(NAVIDAD, true);

    expect(await dia('2026-12-25').findByRole('alert')).toHaveTextContent('Ese día ya pasó.');
    expect(screen.getByRole('switch', { name: NAVIDAD })).not.toBeChecked();
    expect(dia('2026-12-25').getByText('Cerrada: nadie puede agendar ese día.')).toBeOnTheScreen();
  });

  test('agenda-E15 — sin conexión, lo dice junto al día y lo deja como estaba', async () => {
    servidor().interceptar = ({ metodo }) =>
      metodo === 'PUT' ? Promise.reject(new TypeError('Network request failed')) : undefined;
    await abrirLosAsuetos();
    await screen.findByTestId('asueto-2026-12-25');

    await cambiar(NAVIDAD, true);

    expect(await dia('2026-12-25').findByRole('alert')).toHaveTextContent(MENSAJES.sinConexion);
    expect(screen.getByRole('switch', { name: NAVIDAD })).not.toBeChecked();
  });
});

describe('agenda-E16: la lavandería vuelve a cerrar un día de asueto', () => {
  test.each(PLATAFORMAS)(
    'agenda-E16 — (%s) al apagar un día abierto lo manda con abre en false y el día queda cerrado',
    async (plataforma) => {
      servidor().asuetos[0].abre = true;
      await abrirLosAsuetos(plataforma);
      await screen.findByTestId('asueto-2026-12-25');

      await cambiar(NAVIDAD, false);

      await waitFor(() =>
        expect(dia('2026-12-25').getByText('Cerrada: nadie puede agendar ese día.')).toBeOnTheScreen(),
      );
      expect(screen.getByRole('switch', { name: NAVIDAD })).not.toBeChecked();
      expect(decisiones()).toEqual([
        { metodo: 'PUT', ruta: `${API_DE_LOS_ASUETOS}/2026-12-25`, cuerpo: { abre: false } },
      ]);
    },
  );

  test.each(PLATAFORMAS)(
    'agenda-E16 — (%s) con pedidos ese día, el servidor no lo cierra: la app dice cuántos y el día sigue abierto',
    async (plataforma) => {
      servidor().asuetos[0].abre = true;
      servidor().pedidosDelDia.set('2026-12-25', 2);
      await abrirLosAsuetos(plataforma);
      await screen.findByTestId('asueto-2026-12-25');

      await cambiar(NAVIDAD, false);

      expect(await dia('2026-12-25').findByRole('alert')).toHaveTextContent(
        'No se puede cerrar: ya tienes 2 pedido(s) con recolección ese día.',
      );
      expect(screen.getByRole('switch', { name: NAVIDAD })).toBeChecked();
      expect(dia('2026-12-25').getByText('Abierta: ofreces tus horarios de siempre.')).toBeOnTheScreen();
      expect(servidor().asuetos[0].abre).toBe(true);
    },
  );

  test('agenda-E16 — el aviso de un intento se va con el siguiente cambio que sí se guarda', async () => {
    servidor().asuetos[0].abre = true;
    servidor().pedidosDelDia.set('2026-12-25', 1);
    await abrirLosAsuetos();
    await screen.findByTestId('asueto-2026-12-25');
    await cambiar(NAVIDAD, false);
    await dia('2026-12-25').findByRole('alert');

    servidor().pedidosDelDia.delete('2026-12-25');
    await cambiar(NAVIDAD, false);

    await waitFor(() => expect(dia('2026-12-25').queryByRole('alert')).not.toBeOnTheScreen());
    expect(screen.getByRole('switch', { name: NAVIDAD })).not.toBeChecked();
  });
});

describe('agenda-E21: los días de asueto en tableta y en celular', () => {
  test('agenda-E21 — en una tableta la lista va en una columna centrada de 640 dp como máximo', async () => {
    ponerElAnchoDeLaPantalla(ANCHO_DE_TABLETA);
    await abrirLosAsuetos();
    await screen.findByTestId('asueto-2026-12-25');

    expect(screen.getByTestId('contenido')).toHaveStyle({ maxWidth: 640, alignSelf: 'center', width: '100%' });
  });

  test('agenda-E21 — en un celular ocupa todo el ancho', async () => {
    await abrirLosAsuetos();
    await screen.findByTestId('asueto-2026-12-25');

    expect(screen.getByTestId('contenido')).not.toHaveStyle({ maxWidth: 640 });
  });
});
