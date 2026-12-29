// Spec: openspec/changes/repartidor/specs/repartidor/spec.md, repartidor-E14 (tarea 3.5; implementación provisional de
// DD-054, que sigue abierta). Al tocar el aviso de un pedido asignado, el repartidor llega a la lista de sus pedidos. El
// servidor manda en data { tipo: "pedido_asignado", pedido: <id_publico> } (servidor/app/Avisos/MensajeDeAsignacion.php).
//
// Se abre la app real con la sesión de una cuenta de repartidor activo, en Android con el archivo de Firebase, con el
// servidor simulado de __tests__/apoyo/repartidor.ts. El toque llega por la simulación de
// __mocks__/@react-native-firebase/messaging.ts. Que el aviso llegue a un teléfono de verdad espera las llaves de
// Firebase (avisos-E17).
import * as Mensajeria from '@react-native-firebase/messaging';
import Constants, { ExecutionEnvironment } from 'expo-constants';
import { act, screen, waitFor } from 'expo-router/testing-library';
import { Platform } from 'react-native';

import {
  abrirLaAppConSesion,
  PRIMERO,
  RUTA_DE_LAS_ESTADISTICAS,
  RUTA_DE_LOS_PEDIDOS,
  usarElServidorDelRepartidor,
} from '../apoyo/repartidor';

// La primera pantalla tarda más mientras Jest prepara el entorno.
jest.setTimeout(60_000);

const servidor = usarElServidorDelRepartidor('modulo-c-aviso');

// La simulación de __mocks__/, la misma instancia que importa la app.
const mensajeria = Mensajeria as unknown as typeof import('../../__mocks__/@react-native-firebase/messaging');
const configuracionDeLaApp = Constants.expoConfig as { extra?: Record<string, unknown> };

const ASIGNADO = { data: { tipo: 'pedido_asignado', pedido: PRIMERO.id_publico } };

async function tocarElAviso(mensaje: Parameters<typeof mensajeria.__tocarElAviso>[0]) {
  await act(async () => {
    mensajeria.__tocarElAviso(mensaje);
  });
}

beforeEach(() => {
  mensajeria.__reiniciar();
  jest.replaceProperty(Constants, 'executionEnvironment', ExecutionEnvironment.Bare);
  jest.spyOn(Platform, 'Version', 'get').mockReturnValue(31);
  configuracionDeLaApp.extra = { firebaseEnAndroid: true };
});

afterEach(() => {
  delete configuracionDeLaApp.extra;
});

describe('repartidor-E14: el aviso de un pedido asignado abre la lista', () => {
  test('repartidor-E14 — con la app al fondo en otra pantalla, tocar el aviso lleva a sus pedidos, con el que se le asignó', async () => {
    await abrirLaAppConSesion('android', RUTA_DE_LAS_ESTADISTICAS);
    await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LAS_ESTADISTICAS));
    servidor().ofrecer(PRIMERO);

    await tocarElAviso(ASIGNADO);

    await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LOS_PEDIDOS));
    expect(await screen.findByTestId(`pedido-${PRIMERO.id_publico}`)).toBeOnTheScreen();
  });

  test('repartidor-E14 — con la app cerrada, el teléfono la abre en sus pedidos', async () => {
    servidor().ofrecer(PRIMERO);
    await abrirLaAppConSesion('android', '/');

    expect(await screen.findByTestId(`pedido-${PRIMERO.id_publico}`)).toBeOnTheScreen();
    expect(screen).toHavePathname(RUTA_DE_LOS_PEDIDOS);
  });

  test('repartidor-E14 — otro aviso no lo saca de la pantalla en la que está', async () => {
    await abrirLaAppConSesion('android', RUTA_DE_LAS_ESTADISTICAS);
    await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LAS_ESTADISTICAS));

    await tocarElAviso({ data: { tipo: 'cambio_de_estado', pedido: PRIMERO.id_publico } });
    await tocarElAviso({});

    expect(screen).toHavePathname(RUTA_DE_LAS_ESTADISTICAS);
  });
});
