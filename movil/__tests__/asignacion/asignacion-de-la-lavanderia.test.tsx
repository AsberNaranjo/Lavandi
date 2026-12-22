// Spec: openspec/changes/repartidor/specs/repartidor/spec.md, repartidor-E18, E38 a E42 (tarea 4.8). La lavandería
// asigna su pedido a uno de sus repartidores (C-260: "lavanderia asigna" a sus repartidores directos;
// NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #2, sin asignación automática): en la tarjeta del pedido que ya
// aceptó, "Repartidor: …" y "Asignar repartidor" o "Reasignar", que abre la asignación; ahí elige a uno de los suyos, lo
// confirma con el folio y el nombre, y la app manda POST /api/lavanderia/pedidos/{id_publico}/asignacion con
// { repartidor }. Se abre la app real con la sesión de una cuenta de socio lavandería, en iPhone y en Android, con el
// servidor simulado (__tests__/apoyo/lavanderia.ts).
import { fireEvent, screen, waitFor, within } from 'expo-router/testing-library';

import { MENSAJES } from '../../src/acceso/mensajes';
import { dialogosDeLosPedidos, responderLosDialogos } from '../apoyo/dialogos';
import {
  abrirLaAppConSesion,
  NUEVO,
  OTRO,
  PLATAFORMAS,
  REPARTIDORES_DE_LA_LAVANDERIA,
  respuesta,
  RUTA_DE_LOS_PEDIDOS,
  usarElServidorDeLaLavanderia,
  type Plataforma,
} from '../apoyo/lavanderia';

jest.setTimeout(60_000);

const servidor = usarElServidorDeLaLavanderia('lavanderia-asignacion');

const [BETO, CARLA] = REPARTIDORES_DE_LA_LAVANDERIA;
const RUTA_DE_LA_ASIGNACION = `${RUTA_DE_LOS_PEDIDOS}/asignacion/${OTRO.id_publico}`;
const ASIGNAR_OTRO = `/lavanderia/pedidos/${OTRO.id_publico}/asignacion`;

function tarjeta(id: string) {
  return within(screen.getByTestId(`pedido-${id}`));
}

/** Abre la lista con el pedido nuevo por aceptar y el otro ya aceptado. */
async function abrirLaLista(plataforma: Plataforma) {
  servidor().poner('confirmado', NUEVO);
  servidor().poner('aceptado', OTRO);
  await abrirLaAppConSesion(plataforma, RUTA_DE_LOS_PEDIDOS);
  await screen.findByTestId(`pedido-${OTRO.id_publico}`);
}

/** Abre la lista, toca "Asignar repartidor" en el pedido aceptado y espera la asignación con sus repartidores. */
async function abrirLaAsignacion(plataforma: Plataforma) {
  await abrirLaLista(plataforma);
  await fireEvent.press(tarjeta(OTRO.id_publico).getByRole('link', { name: `Asignar repartidor al pedido ${OTRO.folio}` }));
  await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LA_ASIGNACION));
  await screen.findByTestId(`repartidor-${BETO.id_publico}`);
}

function asignaciones() {
  return servidor()
    .peticiones()
    .filter(({ metodo, ruta }) => metodo === 'POST' && ruta === ASIGNAR_OTRO)
    .map(({ cuerpo }) => cuerpo);
}

describe('repartidor-E41 y E42: la lavandería asigna su pedido a uno de sus repartidores', () => {
  test.each(PLATAFORMAS)(
    'repartidor-E41 y E53 — (%s) en el pedido aceptado, "Asignar repartidor" abre sus repartidores; al elegir uno y confirmarlo, la app lo manda, vuelve a la lista y la tarjeta dice "por aceptar" y "Reasignar"',
    async (plataforma) => {
      await abrirLaAsignacion(plataforma);

      // El pedido, sin repartidor, y los dos de la lavandería con su vehículo.
      expect(within(screen.getByTestId(`pedido-${OTRO.id_publico}`)).getByText('Sin repartidor')).toBeOnTheScreen();
      const beto = within(screen.getByTestId(`repartidor-${BETO.id_publico}`));
      expect(beto.getByText('Beto de prueba')).toBeOnTheScreen();
      // repartidor-E53: la pantalla dice que son los suyos.
      expect(beto.getByText('Motocicleta')).toBeOnTheScreen();
      expect(beto.getByText('De tu lavandería')).toBeOnTheScreen();
      expect(screen.getByRole('header', { name: 'Tus repartidores' })).toBeOnTheScreen();
      expect(screen.getByText(/^Solo salen los repartidores de tu lavandería/)).toBeOnTheScreen();
      expect(within(screen.getByTestId(`repartidor-${CARLA.id_publico}`)).getByText('Carla de prueba')).toBeOnTheScreen();

      await fireEvent.press(screen.getByRole('button', { name: 'Asignar a Beto de prueba' }));

      expect(dialogosDeLosPedidos()).toEqual([
        {
          titulo: `¿Asignar el pedido ${OTRO.folio} a Beto de prueba?`,
          texto: 'Le llega para aceptarlo o rechazarlo.',
          botones: ['Cancelar', 'Asignar'],
        },
      ]);
      await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LOS_PEDIDOS));
      expect(asignaciones()).toEqual([{ repartidor: BETO.id_publico }]);
      const otro = tarjeta(OTRO.id_publico);
      expect(await otro.findByText('Repartidor: Beto de prueba · por aceptar')).toBeOnTheScreen();
      expect(otro.getByRole('link', { name: `Reasignar al pedido ${OTRO.folio}` })).toBeOnTheScreen();
    },
  );

  test('repartidor-E41 — el pedido que espera la respuesta de la lavandería no ofrece la asignación: primero se acepta', async () => {
    await abrirLaLista('android');

    expect(tarjeta(NUEVO.id_publico).queryByRole('link', { name: /Asignar repartidor/ })).not.toBeOnTheScreen();
    expect(tarjeta(NUEVO.id_publico).queryByText(/^Repartidor:/)).not.toBeOnTheScreen();
    expect(tarjeta(OTRO.id_publico).getByText('Repartidor: Sin repartidor')).toBeOnTheScreen();
  });

  test('repartidor-E40 — al reasignar, el diálogo dice que el anterior deja de tenerlo, y el que ya lo tiene dice "Asignado" y no se toca', async () => {
    servidor().asignaciones.set(OTRO.id_publico, { id_publico: BETO.id_publico, nombre: 'Beto de prueba', asignacion: 'aceptado', motivo: null });
    servidor().poner('aceptado', OTRO);
    await abrirLaAppConSesion('ios', RUTA_DE_LOS_PEDIDOS);
    await fireEvent.press(await screen.findByRole('link', { name: `Reasignar al pedido ${OTRO.folio}` }));
    await screen.findByTestId(`repartidor-${BETO.id_publico}`);

    expect(screen.getByRole('button', { name: 'Asignado: Beto de prueba' })).toBeDisabled();
    await fireEvent.press(screen.getByRole('button', { name: 'Asignar a Carla de prueba' }));

    expect(dialogosDeLosPedidos()[0]?.texto).toBe('Le llega para aceptarlo o rechazarlo. Beto de prueba deja de tenerlo.');
    await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LOS_PEDIDOS));
    expect(asignaciones()).toEqual([{ repartidor: CARLA.id_publico }]);
  });

  test('repartidor-E18 y E54 — el pedido que el repartidor rechazó dice "Falta repartidor", quién y por qué; "Asignar a otro" abre la lista, que marca a quien lo rechazó', async () => {
    servidor().asignaciones.set(OTRO.id_publico, {
      id_publico: BETO.id_publico,
      nombre: 'Beto de prueba',
      asignacion: 'rechazado',
      motivo: 'Se me ponchó la llanta.',
    });
    await abrirLaLista('android');

    const otro = tarjeta(OTRO.id_publico);
    expect(otro.getByText('Falta repartidor')).toBeOnTheScreen();
    expect(otro.getByText('Beto de prueba lo rechazó: Se me ponchó la llanta.')).toBeOnTheScreen();
    await fireEvent.press(otro.getByRole('button', { name: `Asignar a otro el pedido ${OTRO.folio}` }));

    await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LA_ASIGNACION));
    const beto = within(await screen.findByTestId(`repartidor-${BETO.id_publico}`));
    expect(beto.getByText('Rechazó este pedido')).toBeOnTheScreen();
    expect(within(screen.getByTestId(`repartidor-${CARLA.id_publico}`)).queryByText('Rechazó este pedido')).toBeNull();
  });

  test('repartidor-E38 — con "Cancelar" en el diálogo no se manda nada', async () => {
    await abrirLaAsignacion('android');
    responderLosDialogos('cancelar');

    await fireEvent.press(screen.getByRole('button', { name: 'Asignar a Beto de prueba' }));

    expect(asignaciones()).toEqual([]);
    expect(screen).toHavePathname(RUTA_DE_LA_ASIGNACION);
  });

  test('repartidor-E41 — sin repartidores ligados, la pantalla dice que la administración los liga', async () => {
    servidor().repartidores = [];
    servidor().poner('aceptado', OTRO);
    await abrirLaAppConSesion('ios', RUTA_DE_LA_ASIGNACION);

    expect(
      await screen.findByText(
        'No tienes repartidores activos. Regístralos en "Mis repartidores"; podrás asignarles pedidos cuando la administración los autorice.',
      ),
    ).toBeOnTheScreen();
  });

  test('repartidor-E41 — si el servidor ya no acepta a ese repartidor (422), su mensaje va arriba, la app no regresa y vuelve a pedir la lista', async () => {
    await abrirLaAsignacion('android');
    const mensaje = 'Ese repartidor no se puede asignar a este pedido. Elige otro de la lista.';
    servidor().interceptar = ({ metodo, ruta }) =>
      metodo === 'POST' && ruta === ASIGNAR_OTRO ? respuesta(422, { message: mensaje, errors: { repartidor: [mensaje] } }) : undefined;
    const consultasAntes = servidor().peticiones().filter(({ ruta }) => ruta.endsWith('/repartidores')).length;

    await fireEvent.press(screen.getByRole('button', { name: 'Asignar a Beto de prueba' }));

    expect(await screen.findByText(mensaje)).toBeOnTheScreen();
    expect(screen).toHavePathname(RUTA_DE_LA_ASIGNACION);
    await waitFor(() =>
      expect(servidor().peticiones().filter(({ ruta }) => ruta.endsWith('/repartidores')).length).toBeGreaterThan(consultasAntes),
    );
  });

  test('repartidor-E38 — sin conexión, el mensaje general de la app y el pedido sin asignar', async () => {
    await abrirLaAsignacion('ios');
    servidor().interceptar = ({ metodo, ruta }) => {
      if (metodo === 'POST' && ruta === ASIGNAR_OTRO) {
        throw new TypeError('Network request failed');
      }
      return undefined;
    };

    await fireEvent.press(screen.getByRole('button', { name: 'Asignar a Beto de prueba' }));

    expect(await screen.findByText(MENSAJES.sinConexion)).toBeOnTheScreen();
    expect(servidor().repartidorDe(OTRO)).toBeNull();
  });
});
