// La pantalla desplazable cuando lo que muestra se achica, como la lista del repartidor al entregar su último pedido
// (repartidor-E23). Android no regresa solo el desplazamiento: la lista vacía quedaba recorrida, con el título fuera de la
// vista, hasta que la persona la tocaba (se vio en el emulador el 2026-12-17). Lo resuelve src/piezas/Pantalla.tsx.
//
// En Jest no hay medidas: el alto de la vista, el del contenido y lo recorrido se simulan con sus eventos.
import { fireEvent, render, screen } from '@testing-library/react-native';
import { ScrollView, Text } from 'react-native';

import { Pantalla } from '../../src/piezas/Pantalla';

const ALTO_DE_LA_VISTA = 800;

async function laPantallaRecorrida(recorrido: number) {
  const desplazar = jest.spyOn(ScrollView.prototype, 'scrollTo');
  desplazar.mockClear();
  await render(
    <Pantalla desplazable>
      <Text>Pedidos asignados</Text>
    </Pantalla>,
  );
  const vista = screen.getByTestId('desplazamiento');
  await fireEvent(vista, 'layout', { nativeEvent: { layout: { x: 0, y: 0, width: 400, height: ALTO_DE_LA_VISTA } } });
  await fireEvent(vista, 'contentSizeChange', 400, 1500);
  await fireEvent.scroll(vista, { nativeEvent: { contentOffset: { x: 0, y: recorrido } } });
  return { vista, desplazar };
}

afterEach(() => {
  jest.restoreAllMocks();
});

describe('repartidor-E23: después de entregar, la lista se ve desde donde debe', () => {
  test('repartidor-E23 — si lo que queda cabe en la pantalla, regresa al principio y el título se ve', async () => {
    const { vista, desplazar } = await laPantallaRecorrida(300);

    await fireEvent(vista, 'contentSizeChange', 400, ALTO_DE_LA_VISTA);

    expect(desplazar).toHaveBeenCalledTimes(1);
    expect(desplazar).toHaveBeenCalledWith({ y: 0, animated: false });
  });

  test('repartidor-E23 — si lo que queda no cabe, se recorre solo hasta su final', async () => {
    const { vista, desplazar } = await laPantallaRecorrida(600);

    await fireEvent(vista, 'contentSizeChange', 400, 1000);

    expect(desplazar).toHaveBeenCalledWith({ y: 1000 - ALTO_DE_LA_VISTA, animated: false });
  });

  test('repartidor-E23 — si lo recorrido sigue cabiendo, la pantalla no se mueve', async () => {
    const { vista, desplazar } = await laPantallaRecorrida(100);

    await fireEvent(vista, 'contentSizeChange', 400, 1400);

    expect(desplazar).not.toHaveBeenCalled();
  });
});
