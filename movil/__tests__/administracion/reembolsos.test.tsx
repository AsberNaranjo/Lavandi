// Spec: openspec/changes/pago/specs/pago/spec.md, pago-E26 y pago-E27; tarea 6.4 de openspec/changes/pago/tasks.md.
//
// "Reembolsos por atender" en la app de la administración: los reembolsos que la pasarela no devolvió (el efectivo de
// OXXO, los que se quedaron sin respuesta y los que la pasarela rechazó), "Marcar como resuelto" con la nota de cómo se
// devolvió el dinero, y "Reintentar en la pasarela" en el que se quedó sin respuesta. Se llega desde su renglón en
// "Para atender" del tablero.
//
// Se abre la app real, con las rutas de movil/app/ (ADR-0017), en iPhone y en Android, con el servidor simulado de la
// administración (__tests__/apoyo/administracion.ts) y las rutas de los reembolsos (__tests__/apoyo/administracion/
// reembolsos.ts), con el contrato de ReembolsosController.
import { fireEvent, screen, waitFor, within } from 'expo-router/testing-library';

import { MENSAJES } from '../../src/acceso/mensajes';
import {
  abrirLaAppConLaAdministracion,
  PLATAFORMAS,
  respuesta,
  RUTA_DEL_INICIO,
  usarElServidorDeLaAdministracion,
  type Plataforma,
} from '../apoyo/administracion';
import { ReembolsosDelServidor } from '../apoyo/administracion/reembolsos';

jest.setTimeout(60_000);

const servidor = usarElServidorDeLaAdministracion('administracion-reembolsos');

const RUTA_DE_LOS_REEMBOLSOS = '/administracion/reembolsos';

let reembolsos: ReembolsosDelServidor;

beforeEach(() => {
  reembolsos = new ReembolsosDelServidor(servidor());
  servidor().agregar(reembolsos.manejador);
});

/** Abre la app con la sesión de la administración en los reembolsos, y espera a que llegue la lista. */
async function abrirLosReembolsos(plataforma: Plataforma) {
  await abrirLaAppConLaAdministracion(plataforma, RUTA_DE_LOS_REEMBOLSOS);
  await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LOS_REEMBOLSOS));
  expect(await screen.findByRole('header', { name: 'Reembolsos por atender' })).toBeOnTheScreen();
}

function tarjeta(idPublico: string) {
  return screen.getByTestId(`reembolso-${idPublico}`);
}

describe('Reembolsos por atender', () => {
  it.each(PLATAFORMAS)(
    'pago-E27 — (%s) el renglón de "Para atender" del tablero cuenta los reembolsos y lleva a su pantalla',
    async (plataforma) => {
      await abrirLaAppConLaAdministracion(plataforma, RUTA_DEL_INICIO);

      const renglon = await screen.findByRole('link', {
        name: 'Reembolsos por atender: 3. B3V7N1QS · Plaza de prueba Durango, K8M2Q4ZT · Plaza de prueba Torreón y 1 más',
      });
      expect(renglon).toHaveProp('accessibilityHint', 'Abre los reembolsos por atender');

      await fireEvent.press(renglon);
      await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LOS_REEMBOLSOS));
      expect(await screen.findByText('Pedido B3V7N1QS · Plaza de prueba Durango')).toBeOnTheScreen();
    },
  );

  it.each(PLATAFORMAS)(
    'pago-E27 — (%s) cada reembolso dice su pedido, su plaza, el monto, con qué se pagó, qué falta y por qué se devuelve; solo el que se quedó sin respuesta ofrece reintentar',
    async (plataforma) => {
      await abrirLosReembolsos(plataforma);

      const efectivo = await waitFor(() => tarjeta('reembolso-efectivo'));
      expect(within(efectivo).getByText('Pedido B3V7N1QS · Plaza de prueba Durango')).toBeOnTheScreen();
      expect(within(efectivo).getByText('$180.00 · pagó en efectivo en OXXO')).toBeOnTheScreen();
      expect(within(efectivo).getByText('Pagó en OXXO: devolver por otro medio')).toBeOnTheScreen();
      expect(within(efectivo).getByText('La lavandería rechazó el pedido.')).toBeOnTheScreen();
      expect(within(efectivo).queryByText('Reintentar en la pasarela')).toBeNull();

      expect(within(tarjeta('reembolso-sin-respuesta')).getByText('La pasarela no respondió')).toBeOnTheScreen();
      expect(within(tarjeta('reembolso-sin-respuesta')).getByText('Reintentar en la pasarela')).toBeOnTheScreen();
      expect(within(tarjeta('reembolso-fallido')).getByText('La pasarela lo rechazó')).toBeOnTheScreen();
      expect(within(tarjeta('reembolso-fallido')).queryByText('Reintentar en la pasarela')).toBeNull();
    },
  );

  it.each(PLATAFORMAS)(
    'pago-E27 — (%s) "Marcar como resuelto" pide la nota: sin ella no manda nada; con ella, el reembolso sale de la lista',
    async (plataforma) => {
      await abrirLosReembolsos(plataforma);
      const efectivo = await waitFor(() => tarjeta('reembolso-efectivo'));

      await fireEvent.press(within(efectivo).getByRole('button', { name: /^Marcar como resuelto/ }));
      await fireEvent.press(within(efectivo).getByRole('button', { name: /^Guardar/ }));
      expect(await within(efectivo).findByText('Escribe cómo se devolvió el dinero.')).toBeOnTheScreen();
      expect(reembolsos.pedidas()).toEqual(['GET /administracion/reembolsos']);

      await fireEvent.changeText(
        within(efectivo).getByLabelText('Cómo se devolvió'),
        '  Transferencia SPEI de prueba.  ',
      );
      await fireEvent.press(within(efectivo).getByRole('button', { name: /^Guardar/ }));

      expect(await screen.findByText('El reembolso quedó resuelto.')).toBeOnTheScreen();
      expect(screen.queryByTestId('reembolso-reembolso-efectivo')).toBeNull();
      expect(reembolsos.pedidas()).toEqual([
        'GET /administracion/reembolsos',
        'POST /administracion/reembolsos/reembolso-efectivo/resolucion',
      ]);
      const resolucion = servidor()
        .peticiones()
        .find(({ ruta }) => ruta.endsWith('/resolucion'));
      expect(resolucion?.cuerpo).toEqual({
        nota: 'Transferencia SPEI de prueba.',
      });
    },
  );

  it.each(PLATAFORMAS)(
    'pago-E26 — (%s) "Reintentar en la pasarela": si la pasarela lo hace, sale de la lista; si sigue sin responder, se queda con el aviso',
    async (plataforma) => {
      reembolsos.pasarelaSinResponder = true;
      await abrirLosReembolsos(plataforma);
      const sinRespuesta = await waitFor(() => tarjeta('reembolso-sin-respuesta'));

      await fireEvent.press(
        within(sinRespuesta).getByRole('button', {
          name: /^Reintentar en la pasarela/,
        }),
      );
      expect(await screen.findByText('La pasarela sigue sin responder.')).toBeOnTheScreen();
      expect(tarjeta('reembolso-sin-respuesta')).toBeOnTheScreen();

      reembolsos.pasarelaSinResponder = false;
      await fireEvent.press(
        within(tarjeta('reembolso-sin-respuesta')).getByRole('button', {
          name: /^Reintentar en la pasarela/,
        }),
      );
      expect(await screen.findByText('La pasarela hizo el reembolso.')).toBeOnTheScreen();
      expect(screen.queryByTestId('reembolso-reembolso-sin-respuesta')).toBeNull();
    },
  );

  it.each(PLATAFORMAS)(
    'pago-E27 — (%s) si alguien más ya lo resolvió, dice el mensaje del servidor y pide la lista otra vez',
    async (plataforma) => {
      await abrirLosReembolsos(plataforma);
      const efectivo = await waitFor(() => tarjeta('reembolso-efectivo'));
      // Otra cuenta lo resolvió mientras tanto.
      Object.assign(reembolsos.reembolsos[0], {
        razon: null,
        estado: 'reembolsado',
      });

      await fireEvent.press(within(efectivo).getByRole('button', { name: /^Marcar como resuelto/ }));
      await fireEvent.changeText(within(efectivo).getByLabelText('Cómo se devolvió'), 'Transferencia.');
      await fireEvent.press(within(efectivo).getByRole('button', { name: /^Guardar/ }));

      expect(await screen.findByText('Este reembolso ya no está por atender.')).toBeOnTheScreen();
      await waitFor(() => expect(screen.queryByTestId('reembolso-reembolso-efectivo')).toBeNull());
      expect(reembolsos.pedidas().filter((pedida) => pedida === 'GET /administracion/reembolsos')).toHaveLength(2);
    },
  );

  it.each(PLATAFORMAS)(
    'pago-E27 — (%s) si el servidor rechaza la nota o falla, el mensaje va junto a la tarjeta y el reembolso se queda',
    async (plataforma) => {
      const notaLarga = 'La nota no puede pasar de 1000 caracteres.';
      servidor().interceptar = ({ ruta }) => {
        if (ruta.endsWith('/resolucion')) {
          return respuesta(422, { message: notaLarga, errors: { nota: [notaLarga] } });
        }
        return ruta.endsWith('/reintento') ? respuesta(500, { message: 'Server Error' }) : undefined;
      };
      await abrirLosReembolsos(plataforma);

      const sinRespuesta = await waitFor(() => tarjeta('reembolso-sin-respuesta'));
      await fireEvent.press(within(sinRespuesta).getByRole('button', { name: /^Reintentar en la pasarela/ }));
      expect(await within(tarjeta('reembolso-sin-respuesta')).findByText(MENSAJES.servidor)).toBeOnTheScreen();

      const efectivo = tarjeta('reembolso-efectivo');
      await fireEvent.press(within(efectivo).getByRole('button', { name: /^Marcar como resuelto/ }));
      await fireEvent.changeText(within(efectivo).getByLabelText('Cómo se devolvió'), 'Una nota de prueba.');
      await fireEvent.press(within(efectivo).getByRole('button', { name: /^Guardar/ }));
      expect(await within(tarjeta('reembolso-efectivo')).findByText(notaLarga)).toBeOnTheScreen();

      expect(screen.getAllByTestId(/^reembolso-reembolso-/)).toHaveLength(3);
    },
  );

  it.each(PLATAFORMAS)(
    'pago-E27 — (%s) si la lista no llega, lo dice con "Intentar de nuevo", que la pide otra vez',
    async (plataforma) => {
      servidor().interceptar = ({ metodo, ruta }) =>
        metodo === 'GET' && ruta === RUTA_DE_LOS_REEMBOLSOS ? respuesta(500, { message: 'Server Error' }) : undefined;
      await abrirLosReembolsos(plataforma);

      expect(await screen.findByText(MENSAJES.servidor)).toBeOnTheScreen();
      servidor().interceptar = null;
      await fireEvent.press(screen.getByRole('button', { name: 'Intentar de nuevo' }));

      expect(await screen.findByText('Pedido B3V7N1QS · Plaza de prueba Durango')).toBeOnTheScreen();
      expect(screen.queryByText(MENSAJES.servidor)).toBeNull();
    },
  );

  it.each(PLATAFORMAS)('pago-E27 — (%s) sin reembolsos, lo dice', async (plataforma) => {
    reembolsos.reembolsos = [];
    await abrirLosReembolsos(plataforma);

    expect(await screen.findByText('No hay reembolsos por atender.')).toBeOnTheScreen();
  });
});
