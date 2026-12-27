// Spec: openspec/changes/alta-de-lavanderias/specs/alta-lavanderias/spec.md, alta-lavanderias-E04 (tarea 5.1): cómo
// llega la lavandería a su registro (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo B #1). Con la lectura
// provisional de DD-053 (C-256; la DD sigue abierta): la administración da de alta al socio y le manda el correo con el
// enlace para fijar su contraseña (alta-lavanderias-E32, en el servidor); el socio inicia sesión en la app con su correo
// y esa contraseña, entra al Módulo B por su rol y, sin lavandería, la app le abre el registro de la lavandería. El
// registro público no ofrece la lavandería: su nota dice que la cuenta la da la administración.
//
// Se abre la app real, con las rutas de movil/app/ (ADR-0017), en iPhone y en Android, con el servidor simulado de la
// lavandería (__tests__/apoyo/lavanderia.ts).
import { userEvent } from '@testing-library/react-native';
import { screen, waitFor } from 'expo-router/testing-library';

import { TEXTOS_DE_LA_ENTRADA } from '../../src/acceso/textos';
import { leerRol } from '../../src/sesion/almacen';
import { abrirLaAppSinSesion, PLATAFORMAS, usarElServidorDeLaLavanderia } from '../apoyo/lavanderia';

jest.setTimeout(60_000);

const servidor = usarElServidorDeLaLavanderia('alta-entrada');

const RUTA_DEL_REGISTRO_DE_LA_LAVANDERIA = '/lavanderia/registro';

describe('alta-lavanderias-E04: la lavandería llega a su registro por la entrada', () => {
  test.each(PLATAFORMAS)(
    'alta-lavanderias-E04 — (%s) el socio invitado inicia sesión con la contraseña que fijó y la app le abre el registro de su lavandería',
    async (plataforma) => {
      // La cuenta que creó la administración, todavía sin lavandería.
      servidor().lavanderias = [];
      await abrirLaAppSinSesion(plataforma, '/inicio-de-sesion');
      const persona = userEvent.setup();

      await persona.type(await screen.findByLabelText('Correo electrónico'), 'socio.nuevo@ejemplo.com');
      await persona.type(screen.getByLabelText('Contraseña'), 'contrasena-del-socio');
      await persona.press(screen.getByRole('button', { name: 'Iniciar sesión' }));

      await waitFor(() => expect(screen).toHavePathname(RUTA_DEL_REGISTRO_DE_LA_LAVANDERIA));
      expect(await screen.findByRole('header', { name: 'Registrar lavandería' })).toBeOnTheScreen();
      await expect(leerRol()).resolves.toBe('lavanderia');
    },
  );

  test('alta-lavanderias-E04 — el registro de la entrada no ofrece la lavandería: la nota dice que su cuenta la da la administración', async () => {
    await abrirLaAppSinSesion('android', '/inicio-de-sesion');

    await userEvent.setup().press(await screen.findByRole('link', { name: '¿No tienes cuenta? Regístrate' }));

    expect(await screen.findByText(TEXTOS_DE_LA_ENTRADA.tienesUnaLavanderia)).toBeOnTheScreen();
    expect(screen.getAllByRole('tab')).toHaveLength(2);
    expect(screen.queryByRole('tab', { name: /lavander/i })).not.toBeOnTheScreen();
  });
});
