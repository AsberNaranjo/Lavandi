// Spec: openspec/changes/registro-e-inicio-de-sesion/specs/registro/spec.md, registro-E37 y registro-E38 (C-321).
// Arthur, el 2026-12-21: el ojito para ver la contraseña al iniciar sesión, y un botón para reintentar la conexión. Con
// el servidor simulado de la lavandería (__tests__/apoyo/lavanderia.ts): la misma pieza la usan todos los roles.
import { fireEvent, screen, waitFor, within } from 'expo-router/testing-library';

import { MENSAJES } from '../../src/acceso/mensajes';
import {
  abrirLaAppConSesion,
  LAVANDERIA_DEL_SOCIO,
  respuesta,
  RUTA_DE_LOS_PEDIDOS,
  usarElServidorDeLaLavanderia,
  abrirLaAppSinSesion,
} from '../apoyo/lavanderia';

jest.setTimeout(60_000);

const servidor = usarElServidorDeLaLavanderia('ver-contrasena-y-reintentar');
const REINTENTAR = { name: 'Intentar de nuevo' };

function sinRed() {
  servidor().interceptar = () => Promise.reject(new TypeError('Network request failed'));
}

async function escribirLaEntrada() {
  await fireEvent.changeText(await screen.findByLabelText('Correo electrónico'), 'lavanderia@ejemplo.com');
  await fireEvent.changeText(screen.getByLabelText('Contraseña'), 'contrasena-de-prueba');
}

test('registro-E37 — la contraseña nace oculta; el ojo la muestra y la vuelve a ocultar, sin perder lo escrito', async () => {
  await abrirLaAppSinSesion('android', '/inicio-de-sesion');
  await escribirLaEntrada();
  const campo = () => screen.getByLabelText('Contraseña');
  expect(campo()).toHaveProp('secureTextEntry', true);

  await fireEvent.press(screen.getByRole('button', { name: 'Mostrar contraseña' }));
  expect(campo()).toHaveProp('secureTextEntry', false);
  expect(campo()).toHaveDisplayValue('contrasena-de-prueba');

  await fireEvent.press(screen.getByRole('button', { name: 'Ocultar contraseña' }));
  expect(campo()).toHaveProp('secureTextEntry', true);
});

test('registro-E37 — solo la contraseña lleva el ojo', async () => {
  await abrirLaAppSinSesion('android', '/inicio-de-sesion');
  const correo = within(await screen.findByTestId('campo-correo'));
  expect(correo.queryByRole('button')).not.toBeOnTheScreen();
});

test('registro-E38 — sin conexión, "Intentar de nuevo" manda otra vez lo que está escrito y entra', async () => {
  await abrirLaAppSinSesion('android', '/inicio-de-sesion');
  sinRed();
  await escribirLaEntrada();
  await fireEvent.press(screen.getByRole('button', { name: 'Iniciar sesión' }));
  expect(await screen.findByText(MENSAJES.sinConexion)).toBeOnTheScreen();

  servidor().interceptar = null;
  await fireEvent.press(screen.getByRole('button', REINTENTAR));
  await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LOS_PEDIDOS));
});

test('registro-E38 — con las credenciales mal no hay nada que reintentar: solo el mensaje', async () => {
  await abrirLaAppSinSesion('android', '/inicio-de-sesion');
  servidor().interceptar = ({ ruta }) =>
    ruta === '/sesion' ? respuesta(401, { message: 'El correo o la contraseña no son válidos.' }) : undefined;
  await escribirLaEntrada();
  await fireEvent.press(screen.getByRole('button', { name: 'Iniciar sesión' }));

  expect(await screen.findByText('El correo o la contraseña no son válidos.')).toBeOnTheScreen();
  expect(screen.queryByRole('button', REINTENTAR)).not.toBeOnTheScreen();
});

test.each([
  ['los pedidos', RUTA_DE_LOS_PEDIDOS, '/lavanderia/pedidos'],
  ['el historial', '/lavanderia/historial', '/lavanderia/historial'],
  ['las estadísticas', '/lavanderia/estadisticas', '/lavanderia/estadisticas'],
  ['los asuetos', '/lavanderia/asuetos', `/socio/lavanderias/${LAVANDERIA_DEL_SOCIO.id_publico}/asuetos`],
  ['el perfil', '/lavanderia/perfil', `/socio/lavanderias/${LAVANDERIA_DEL_SOCIO.id_publico}`],
])('registro-E38 — %s de la lavandería que no llegaron se vuelven a pedir con el botón', async (_, pantalla, api) => {
  servidor().interceptar = ({ metodo, ruta }) =>
    metodo === 'GET' && ruta === api ? Promise.reject(new TypeError('Network request failed')) : undefined;
  await abrirLaAppConSesion('android', pantalla);
  expect(await screen.findByText(MENSAJES.sinConexion)).toBeOnTheScreen();

  servidor().interceptar = null;
  await fireEvent.press(screen.getByRole('button', REINTENTAR));
  await waitFor(() => expect(screen.queryByText(MENSAJES.sinConexion)).not.toBeOnTheScreen());
  expect(screen.queryByRole('button', REINTENTAR)).not.toBeOnTheScreen();
});
