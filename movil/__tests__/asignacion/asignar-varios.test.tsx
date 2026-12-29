// Spec: openspec/changes/repartidor/specs/repartidor/spec.md, repartidor-E55 (C-327). La lavandería marca varios de sus
// pedidos sin repartidor, elige a uno de los suyos y lo confirma una sola vez; la app manda la asignación de cada uno. Con
// los que quedan, repite con otro repartidor. No hay asignación automática (NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3,
// Módulo C #2). Se abre la app real con el servidor simulado (__tests__/apoyo/lavanderia.ts).
import { fireEvent, screen, waitFor } from 'expo-router/testing-library';

import { DialogoDeLaApp, type BotonDelDialogo } from '../../src/piezas/dialogoDeLaApp';
import {
  abrirLaAppConSesion,
  NUEVO,
  OTRO,
  PLATAFORMAS,
  REPARTIDORES_DE_LA_LAVANDERIA,
  respuesta,
  RUTA_DE_LOS_PEDIDOS,
  TERCERO,
  usarElServidorDeLaLavanderia,
  type Plataforma,
} from '../apoyo/lavanderia';

jest.setTimeout(60_000);

const servidor = usarElServidorDeLaLavanderia('lavanderia-asignar-varios');
const [BETO, CARLA] = REPARTIDORES_DE_LA_LAVANDERIA;

let titulos: string[] = [];

// Contesta "Asignar" en la confirmación y guarda su título.
beforeEach(() => {
  titulos = [];
  jest.spyOn(DialogoDeLaApp, 'alert').mockImplementation((titulo, _texto, botones: BotonDelDialogo[] = []) => {
    titulos.push(titulo);
    botones.find(({ text }) => text === 'Asignar')?.onPress?.();
  });
});

async function abrirVarios(plataforma: Plataforma) {
  servidor().poner('aceptado', NUEVO);
  servidor().poner('aceptado', OTRO);
  servidor().poner('aceptado', TERCERO);
  await abrirLaAppConSesion(plataforma, RUTA_DE_LOS_PEDIDOS);
  await fireEvent.press(await screen.findByRole('button', { name: 'Asignar varios' }));
  await screen.findByTestId(`elegir-${BETO.id_publico}`);
}

function asignados() {
  return servidor()
    .peticiones()
    .filter(({ metodo, ruta }) => metodo === 'POST' && ruta.endsWith('/asignacion'))
    .map(({ ruta, cuerpo }) => [ruta.split('/')[3], (cuerpo as { repartidor: string }).repartidor]);
}

describe('repartidor-E55: la lavandería asigna varios pedidos a la vez', () => {
  test.each(PLATAFORMAS)(
    'repartidor-E55 — (%s) marca dos y elige a Beto, confirma una vez; el que queda se lo da a Carla y regresa a la lista',
    async (plataforma) => {
      await abrirVarios(plataforma);
      expect(screen.getByRole('button', { name: 'Marca al menos un pedido' })).toBeDisabled();

      await fireEvent.press(screen.getByTestId(`marcar-${NUEVO.id_publico}`));
      await fireEvent.press(screen.getByTestId(`marcar-${OTRO.id_publico}`));
      expect(screen.getByTestId(`marcar-${OTRO.id_publico}`)).toBeChecked();
      expect(screen.getByRole('button', { name: 'Elige al repartidor' })).toBeDisabled();
      await fireEvent.press(screen.getByTestId(`elegir-${BETO.id_publico}`));
      await fireEvent.press(screen.getByRole('button', { name: 'Asignar 2 pedidos a Beto de prueba' }));

      expect(await screen.findByText('Asignaste 2 pedidos a Beto de prueba.')).toBeOnTheScreen();
      expect(titulos).toEqual(['¿Asignar 2 pedidos a Beto de prueba?']);
      expect(asignados()).toEqual([
        [NUEVO.id_publico, BETO.id_publico],
        [OTRO.id_publico, BETO.id_publico],
      ]);
      // Solo queda el que no tiene repartidor.
      expect(screen.queryByTestId(`marcar-${NUEVO.id_publico}`)).toBeNull();

      await fireEvent.press(screen.getByRole('link', { name: 'Marcar todos' }));
      await fireEvent.press(await screen.findByTestId(`elegir-${CARLA.id_publico}`));
      await fireEvent.press(screen.getByRole('button', { name: 'Asignar 1 pedido a Carla de prueba' }));

      await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LOS_PEDIDOS));
      expect(asignados()[2]).toEqual([TERCERO.id_publico, CARLA.id_publico]);
      expect(screen.queryByRole('button', { name: 'Asignar varios' })).toBeNull();
    },
  );

  test('repartidor-E55 — si uno no se puede asignar, los demás quedan y la pantalla dice cuál no y por qué', async () => {
    await abrirVarios('android');
    servidor().interceptar = ({ metodo, ruta }) =>
      metodo === 'POST' && ruta === `/lavanderia/pedidos/${NUEVO.id_publico}/asignacion`
        ? respuesta(422, { message: 'No se puede.', errors: { repartidor: ['No se puede.'] } })
        : undefined;

    await fireEvent.press(screen.getByRole('link', { name: 'Marcar todos' }));
    await fireEvent.press(screen.getByTestId(`elegir-${BETO.id_publico}`));
    await fireEvent.press(screen.getByRole('button', { name: 'Asignar 3 pedidos a Beto de prueba' }));

    expect(await screen.findByText(`No se asignó el pedido ${NUEVO.folio}: No se puede.`)).toBeOnTheScreen();
    expect(screen.getByText('Asignaste 2 pedidos a Beto de prueba.')).toBeOnTheScreen();
    expect(screen.getByTestId(`marcar-${NUEVO.id_publico}`)).toBeOnTheScreen();
    expect(screen.queryByTestId(`marcar-${OTRO.id_publico}`)).toBeNull();
  });

  test('repartidor-E55 — con un solo pedido sin repartidor no se ofrece "Asignar varios"', async () => {
    servidor().poner('aceptado', OTRO);
    servidor().poner('confirmado', NUEVO);
    await abrirLaAppConSesion('ios', RUTA_DE_LOS_PEDIDOS);
    await screen.findByTestId(`pedido-${OTRO.id_publico}`);

    expect(screen.queryByRole('button', { name: 'Asignar varios' })).toBeNull();
  });
});
