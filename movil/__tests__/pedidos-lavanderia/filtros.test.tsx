// Spec: openspec/changes/pedidos-de-la-lavanderia/specs/pedidos-lavanderia/spec.md, pedidos-lavanderia-E22 y E23. Los
// filtros de los pedidos de la lavandería, cada uno con cuántos hay, y su orden (C-327 y C-328): Nuevos, Falta
// repartidor, En proceso, Rechazados y Cancelados. Se abre la app real con la sesión de una cuenta de socio lavandería
// (__tests__/apoyo/lavanderia.ts).
import { fireEvent, screen, waitFor } from 'expo-router/testing-library';

import {
  abrirLaAppConSesion,
  NUEVO,
  OTRO,
  PLATAFORMAS,
  respuesta,
  RUTA_DE_LOS_PEDIDOS,
  TERCERO,
  usarElServidorDeLaLavanderia,
  type DatosDelPedido,
} from '../apoyo/lavanderia';

jest.setTimeout(60_000);

const servidor = usarElServidorDeLaLavanderia('lavanderia-filtros');

function otroPedido(numero: number, folio: string, datos: Partial<DatosDelPedido> = {}): DatosDelPedido {
  return { ...NUEVO, id_publico: `01jd8x6m3v2c9q4w5e7r8t0f0${numero}`, folio, ...datos };
}

const LLEGO_ANTES = otroPedido(1, 'ANTES001', { fecha: '2026-12-02', confirmado_en: '2026-12-01T10:00:00Z' });
const LLEGO_DESPUES = otroPedido(2, 'DESPUES2', { fecha: '2026-12-09', confirmado_en: '2026-12-01T20:00:00Z' });
const CANCELADO = otroPedido(3, 'CANCEL03');
const RECHAZADO = otroPedido(4, 'RECHAZ04');

function folios() {
  return screen.queryAllByText(/^Pedido /).map((texto) => texto.props.children.replace('Pedido ', ''));
}

function filtro(nombre: string) {
  return screen.getByRole('tab', { name: nombre });
}

describe('pedidos-lavanderia-E23: los filtros de los pedidos y su orden', () => {
  test.each(PLATAFORMAS)(
    'pedidos-lavanderia-E23 — (%s) cada filtro dice cuántos hay y muestra los suyos; en Todos, el último que llegó va primero, después los que no tienen repartidor y al final lo que está en proceso',
    async (plataforma) => {
      servidor().poner('en_proceso', TERCERO);
      servidor().poner('aceptado', OTRO);
      servidor().poner('confirmado', LLEGO_ANTES);
      servidor().poner('confirmado', LLEGO_DESPUES);
      servidor().poner('cancelado', CANCELADO);
      servidor().poner('rechazado', RECHAZADO);
      await abrirLaAppConSesion(plataforma, RUTA_DE_LOS_PEDIDOS);
      await screen.findByTestId(`pedido-${OTRO.id_publico}`);

      // Los activos; los cerrados solo en su filtro.
      expect(folios()).toEqual(['DESPUES2', 'ANTES001', OTRO.folio, TERCERO.folio]);
      expect(filtro('Todos, 4')).toBeSelected();

      await fireEvent.press(filtro('Nuevos, 2'));
      expect(folios()).toEqual(['DESPUES2', 'ANTES001']);
      await fireEvent.press(filtro('Falta repartidor, 1'));
      expect(folios()).toEqual([OTRO.folio]);
      await fireEvent.press(filtro('En proceso, 1'));
      expect(folios()).toEqual([TERCERO.folio]);
      await fireEvent.press(filtro('Rechazados, 1'));
      expect(folios()).toEqual(['RECHAZ04']);
      await fireEvent.press(filtro('Cancelados, 1'));
      expect(folios()).toEqual(['CANCEL03']);
      expect(filtro('Cancelados, 1')).toBeSelected();
      expect(screen.queryByRole('button', { name: /Aceptar|Rechazar/ })).toBeNull();
    },
  );

  test('pedidos-lavanderia-E23 — el que ya tiene repartidor va en proceso; el que su repartidor rechazó vuelve a Falta repartidor', async () => {
    servidor().poner('aceptado', OTRO);
    servidor().poner('aceptado', TERCERO);
    const beto = { id_publico: 'beto', nombre: 'Beto', motivo: null };
    servidor().asignaciones.set(OTRO.id_publico, { ...beto, asignacion: 'aceptado' });
    servidor().asignaciones.set(TERCERO.id_publico, { ...beto, asignacion: 'rechazado', motivo: 'No puedo.' });
    await abrirLaAppConSesion('android', RUTA_DE_LOS_PEDIDOS);
    await screen.findByTestId(`pedido-${OTRO.id_publico}`);

    // Falta repartidor va antes, aunque su recolección sea después.
    expect(folios()).toEqual([TERCERO.folio, OTRO.folio]);
    await fireEvent.press(filtro('Falta repartidor, 1'));
    expect(folios()).toEqual([TERCERO.folio]);
    await fireEvent.press(filtro('Nuevos, 0'));
    expect(screen.getByText('No tienes pedidos nuevos.')).toBeOnTheScreen();
  });

  test('pedidos-lavanderia-E23 — si los cerrados no llegan, los activos siguen a la vista; su filtro lo dice y se reintenta', async () => {
    servidor().poner('confirmado', NUEVO);
    servidor().poner('cancelado', CANCELADO);
    servidor().interceptar = ({ ruta }) =>
      ruta === '/lavanderia/pedidos/cerrados' ? respuesta(500, { message: 'Error' }) : undefined;
    await abrirLaAppConSesion('ios', RUTA_DE_LOS_PEDIDOS);
    await screen.findByTestId(`pedido-${NUEVO.id_publico}`);
    expect(screen.queryByRole('button', { name: 'Intentar de nuevo' })).toBeNull();

    await fireEvent.press(filtro('Cancelados'));
    const reintentar = await screen.findByRole('button', { name: 'Intentar de nuevo' });
    servidor().interceptar = null;
    await fireEvent.press(reintentar);

    await waitFor(() => expect(folios()).toEqual(['CANCEL03']));
  });
});
