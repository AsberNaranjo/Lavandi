// Spec: openspec/changes/repartidor/specs/repartidor/spec.md, repartidor-E56 y E57 (C-327 y C-328). Los filtros de los
// pedidos del repartidor, cada uno con cuántos hay, y su orden. Se abre la app real con la sesión de una cuenta de
// repartidor (__tests__/apoyo/repartidor.ts).
import { fireEvent, screen, within } from 'expo-router/testing-library';

import {
  abrirLaAppConSesion,
  PLATAFORMAS,
  PRIMERO,
  RUTA_DE_LOS_PEDIDOS,
  SEGUNDO,
  TERCERO,
  usarElServidorDelRepartidor,
} from '../apoyo/repartidor';

jest.setTimeout(60_000);

const servidor = usarElServidorDelRepartidor('modulo-c-filtros');

const NUEVO = { ...PRIMERO, id_publico: '01jd8x6m3v2c9q4w5e7r8t0f05', folio: 'NUEVO005', ofrecido_en: '2026-12-02T10:00:00Z' };
const CANCELADO = { ...PRIMERO, id_publico: '01jd8x6m3v2c9q4w5e7r8t0f06', folio: 'CANCEL06' };

function folios() {
  return screen.queryAllByText(/^Pedido /).map((texto) => texto.props.children.replace('Pedido ', ''));
}

describe('repartidor-E57: los filtros de sus pedidos y su orden', () => {
  test.each(PLATAFORMAS)(
    'repartidor-E57 — (%s) lo último que se le asignó va hasta arriba; cada filtro dice cuántos hay y muestra los suyos',
    async (plataforma) => {
      servidor().poner('listo', PRIMERO);
      servidor().ofrecer(SEGUNDO);
      servidor().ofrecer(NUEVO);
      servidor().poner('cancelado', CANCELADO);
      servidor().poner('aceptado', TERCERO, 'rechazado');
      await abrirLaAppConSesion(plataforma, RUTA_DE_LOS_PEDIDOS);
      await screen.findByTestId(`pedido-${PRIMERO.id_publico}`);

      expect(folios()).toEqual(['NUEVO005', SEGUNDO.folio, PRIMERO.folio]);
      expect(screen.getByRole('tab', { name: 'Todos, 3' })).toBeSelected();

      await fireEvent.press(screen.getByRole('tab', { name: 'Nuevos, 2' }));
      expect(folios()).toEqual(['NUEVO005', SEGUNDO.folio]);
      await fireEvent.press(screen.getByRole('tab', { name: 'En curso, 1' }));
      expect(folios()).toEqual([PRIMERO.folio]);

      await fireEvent.press(screen.getByRole('tab', { name: 'Rechazados, 1' }));
      expect(folios()).toEqual([TERCERO.folio]);
      expect(within(screen.getByTestId(`pedido-${TERCERO.id_publico}`)).getByText('Lo rechazaste')).toBeOnTheScreen();
      await fireEvent.press(screen.getByRole('tab', { name: 'Cancelados, 1' }));
      expect(folios()).toEqual(['CANCEL06']);
      expect(within(screen.getByTestId(`pedido-${CANCELADO.id_publico}`)).getByText('Cancelado')).toBeOnTheScreen();
    },
  );

  test('repartidor-E57 — un filtro sin pedidos lo dice', async () => {
    servidor().poner('listo', PRIMERO);
    await abrirLaAppConSesion('android', RUTA_DE_LOS_PEDIDOS);
    await screen.findByTestId(`pedido-${PRIMERO.id_publico}`);

    await fireEvent.press(screen.getByRole('tab', { name: 'Nuevos, 0' }));
    expect(screen.getByText('No tienes pedidos nuevos.')).toBeOnTheScreen();
  });
});
