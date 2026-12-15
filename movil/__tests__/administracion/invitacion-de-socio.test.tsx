// Spec: openspec/changes/administracion-en-la-app/specs/administracion-en-la-app/spec.md, administracion-app-E82. El
// alta del socio lavandería desde la administración en la app (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #1;
// C-256; A7 de la auditoría del 2026-12-07; lectura provisional de DD-053): desde la lista de lavanderías, "Invitar
// socio lavandería" abre su pantalla; la administración escribe el correo y, si quiere, el nombre; "Mandar invitación"
// los manda (POST /api/administracion/lavanderias/invitaciones) y la pantalla dice a quién salió. El error de cada campo
// es el del servidor, junto a su campo.
//
// Se abre la app real, con las rutas de movil/app/ (ADR-0017), con la sesión de la administración y el servidor simulado
// de las lavanderías (__tests__/apoyo/administracion/lavanderias.ts), comparado con el real en contratos.test.ts.
import { userEvent } from '@testing-library/react-native';
import { fireEvent, screen, waitFor } from 'expo-router/testing-library';

import { TEXTOS_DE_LAS_LAVANDERIAS as TEXTOS } from '../../src/administracion/lavanderias/textos';
import { abrirLaAppConLaAdministracion, PLATAFORMAS, usarElServidorDeLaAdministracion } from '../apoyo/administracion';
import {
  CORREO_CON_CUENTA,
  CORREO_DE_OTRA_CUENTA,
  LavanderiasDelServidor,
  RUTA_DE_LAS_INVITACIONES,
  RUTA_DE_LAS_LAVANDERIAS,
  SIN_CORREO,
} from '../apoyo/administracion/lavanderias';

jest.setTimeout(60_000);

const servidor = usarElServidorDeLaAdministracion('administracion-invitacion');
let lavanderias: LavanderiasDelServidor;

const RUTA_DE_LA_PANTALLA = `${RUTA_DE_LAS_LAVANDERIAS}/invitar`;

beforeEach(() => {
  lavanderias = new LavanderiasDelServidor(servidor());
});

/** Las invitaciones que la app mandó, con su cuerpo. */
function invitaciones() {
  return servidor()
    .peticiones()
    .filter(({ metodo, ruta }) => metodo === 'POST' && ruta === RUTA_DE_LAS_INVITACIONES)
    .map(({ cuerpo }) => cuerpo);
}

async function escribir(etiqueta: string, texto: string) {
  await fireEvent.changeText(screen.getByLabelText(etiqueta), texto);
}

async function mandar() {
  await fireEvent.press(screen.getByRole('button', { name: TEXTOS.mandarInvitacion }));
}

describe('administracion-app-E82: la administración invita al socio lavandería', () => {
  test.each(PLATAFORMAS)(
    'administracion-app-E82 — (%s) "Invitar socio lavandería" de la lista abre la invitación',
    async (plataforma) => {
      await abrirLaAppConLaAdministracion(plataforma, RUTA_DE_LAS_LAVANDERIAS);

      await userEvent.setup().press(await screen.findByRole('button', { name: TEXTOS.invitarSocio }));

      await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LA_PANTALLA));
      expect(await screen.findByRole('header', { name: TEXTOS.invitarSocio })).toBeOnTheScreen();
      expect(screen.getByText(TEXTOS.queHaceLaInvitacion)).toBeOnTheScreen();
    },
  );

  test.each(PLATAFORMAS)(
    'administracion-app-E82 — (%s) manda el correo y el nombre como se escribieron, dice a quién salió y vacía los campos',
    async (plataforma) => {
      await abrirLaAppConLaAdministracion(plataforma, RUTA_DE_LA_PANTALLA);
      await screen.findByLabelText(TEXTOS.correoDelSocio);

      await escribir(TEXTOS.correoDelSocio, 'socio.nuevo@ejemplo.com');
      await escribir(TEXTOS.nombreDelSocio, 'Ana Pérez');
      await mandar();

      expect(await screen.findByText('Le mandamos la invitación a socio.nuevo@ejemplo.com.')).toBeOnTheScreen();
      expect(invitaciones()).toEqual([{ correo: 'socio.nuevo@ejemplo.com', nombre: 'Ana Pérez' }]);
      expect(lavanderias.socios.get('socio.nuevo@ejemplo.com')).toBe('Ana Pérez');
      expect(screen.getByLabelText(TEXTOS.correoDelSocio)).toHaveDisplayValue('');
      expect(screen.getByLabelText(TEXTOS.nombreDelSocio)).toHaveDisplayValue('');
    },
  );

  test('administracion-app-E82 — con el correo de un socio que ya existe, dice que le volvió a mandar el enlace', async () => {
    lavanderias.socios.set('socio.nuevo@ejemplo.com', null);
    await abrirLaAppConLaAdministracion('android', RUTA_DE_LA_PANTALLA);
    await screen.findByLabelText(TEXTOS.correoDelSocio);

    await escribir(TEXTOS.correoDelSocio, 'socio.nuevo@ejemplo.com');
    await mandar();

    expect(
      await screen.findByText('socio.nuevo@ejemplo.com ya tenía su cuenta de socio: le volvimos a mandar el enlace.'),
    ).toBeOnTheScreen();
    expect(lavanderias.invitacionesMandadas).toBe(1);
  });

  test.each(PLATAFORMAS)(
    'administracion-app-E82 — (%s) sin correo, o con el de una cuenta de otro rol, el error del servidor va junto al campo y lo escrito se queda',
    async (plataforma) => {
      await abrirLaAppConLaAdministracion(plataforma, RUTA_DE_LA_PANTALLA);
      await screen.findByLabelText(TEXTOS.correoDelSocio);

      await mandar();
      expect(await screen.findByText(SIN_CORREO)).toBeOnTheScreen();

      await escribir(TEXTOS.correoDelSocio, CORREO_DE_OTRA_CUENTA);
      await mandar();
      expect(await screen.findByText(CORREO_CON_CUENTA)).toBeOnTheScreen();
      expect(screen.getByLabelText(TEXTOS.correoDelSocio)).toHaveDisplayValue(CORREO_DE_OTRA_CUENTA);
      expect(lavanderias.invitacionesMandadas).toBe(0);
    },
  );

  test('administracion-app-E82 — "Volver a las lavanderías" regresa a la lista', async () => {
    await abrirLaAppConLaAdministracion('ios', RUTA_DE_LAS_LAVANDERIAS);
    await userEvent.setup().press(await screen.findByRole('button', { name: TEXTOS.invitarSocio }));
    await screen.findByRole('header', { name: TEXTOS.invitarSocio });

    await userEvent.setup().press(screen.getByRole('button', { name: TEXTOS.volverALasLavanderias }));

    await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LAS_LAVANDERIAS));
  });
});
