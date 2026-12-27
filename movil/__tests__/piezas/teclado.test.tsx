// UX-01 de la reauditoría del 2026-12-08 y E11 de la prueba como cliente nuevo del 2026-12-15: el teclado tapaba el campo
// en el que se escribía. La pieza de pantalla común (src/piezas/Pantalla.tsx) deja lo que se ve encima del teclado en
// Android y en iPhone, y en las pantallas desplazables recorre lo justo para que el campo con el foco quede a la vista.
//
// En Jest no hay teclado: sus avisos se simulan con el emisor de eventos de React Native, el mismo que escucha Keyboard,
// y la posición del campo en la ventana, con su measureInWindow. Que el teclado no tape el campo se revisa además en un
// teléfono real.
import { act, fireEvent, render, screen } from '@testing-library/react-native';
import { createRef, type ComponentRef } from 'react';
import { DeviceEventEmitter, Platform, ScrollView, Text, TextInput } from 'react-native';

import { Pantalla } from '../../src/piezas/Pantalla';
import { espaciado } from '../../src/tema/theme';

const MARGEN = espaciado[4];
// Dónde empieza el teclado en la ventana, y dónde está el campo con el foco.
const ARRIBA_DEL_TECLADO = 500;
const CAMPO = { y: 700, alto: 48 };

async function elTecladoSale(arriba = ARRIBA_DEL_TECLADO) {
  await act(async () => {
    DeviceEventEmitter.emit('keyboardDidShow', {
      endCoordinates: { screenX: 0, screenY: arriba, width: 400, height: 900 - arriba },
      duration: 0,
      easing: 'keyboard',
    });
  });
}

async function elTecladoSeVa() {
  await act(async () => {
    DeviceEventEmitter.emit('keyboardDidHide', {
      endCoordinates: { screenX: 0, screenY: 900, width: 400, height: 0 },
      duration: 0,
      easing: 'keyboard',
    });
  });
}

/** El campo con el foco está en esa posición de la ventana. */
function campoConFocoEn({ y, alto }: { y: number; alto: number }) {
  jest.spyOn(TextInput.State, 'currentlyFocusedInput').mockReturnValue({
    measureInWindow: (alMedir: (x: number, y: number, ancho: number, alto: number) => void) => alMedir(0, y, 300, alto),
  } as unknown as ReturnType<typeof TextInput.State.currentlyFocusedInput>);
}

/** El scrollTo de los desplazamientos, sin las llamadas de las pruebas anteriores. */
function espiarElDesplazamiento() {
  const desplazar = jest.spyOn(ScrollView.prototype, 'scrollTo');
  desplazar.mockClear();
  return desplazar;
}

afterEach(() => {
  jest.restoreAllMocks();
});

describe('UX-01: el teclado no tapa lo que se escribe', () => {
  test.each(['ios', 'android'] as const)(
    'UX-01 — (%s) el marco va sobre el teclado con "padding", con los botones fijos dentro, que suben con él',
    async (plataforma) => {
      jest.replaceProperty(Platform, 'OS', plataforma);

      await render(
        <Pantalla desplazable acciones={<Text>Continuar</Text>}>
          <Text>Contenido</Text>
        </Pantalla>,
      );

      const marco = screen.getByTestId('sobre-el-teclado');
      expect(marco).toContainElement(screen.getByTestId('acciones'));
      expect(marco).toContainElement(screen.getByTestId('desplazamiento'));
      // El marco ocupa 800 de alto desde arriba; el teclado empieza en 500: le deja 300 abajo. En iPhone el aviso es
      // keyboardWillShow; en Android, keyboardDidShow.
      await fireEvent(marco, 'layout', { persist: () => {}, nativeEvent: { layout: { x: 0, y: 0, width: 400, height: 800 } } });
      await act(async () => {
        DeviceEventEmitter.emit(plataforma === 'ios' ? 'keyboardWillShow' : 'keyboardDidShow', {
          endCoordinates: { screenX: 0, screenY: ARRIBA_DEL_TECLADO, width: 400, height: 400 },
          duration: 0,
          easing: 'keyboard',
        });
      });
      expect(screen.getByTestId('sobre-el-teclado')).toHaveStyle({ paddingBottom: 800 - ARRIBA_DEL_TECLADO });
    },
  );

  test('UX-01 — cuando sale el teclado, la pantalla se recorre lo justo para que el campo con el foco quede encima, con su margen', async () => {
    const desplazar = espiarElDesplazamiento();
    await render(
      <Pantalla desplazable>
        <Text>Formulario</Text>
      </Pantalla>,
    );
    campoConFocoEn(CAMPO);

    await elTecladoSale();

    expect(desplazar).toHaveBeenCalledWith({ y: CAMPO.y + CAMPO.alto + MARGEN - ARRIBA_DEL_TECLADO, animated: true });
  });

  test('UX-01 — si ya se había desplazado, suma lo que ya recorrió', async () => {
    const desplazar = espiarElDesplazamiento();
    await render(
      <Pantalla desplazable>
        <Text>Formulario</Text>
      </Pantalla>,
    );
    await fireEvent.scroll(screen.getByTestId('desplazamiento'), { nativeEvent: { contentOffset: { x: 0, y: 120 } } });
    campoConFocoEn(CAMPO);

    await elTecladoSale();

    expect(desplazar).toHaveBeenCalledWith({
      y: 120 + CAMPO.y + CAMPO.alto + MARGEN - ARRIBA_DEL_TECLADO,
      animated: true,
    });
  });

  test('UX-01 — si el campo ya se ve encima del teclado, no mueve nada', async () => {
    const desplazar = espiarElDesplazamiento();
    await render(
      <Pantalla desplazable>
        <Text>Formulario</Text>
      </Pantalla>,
    );
    campoConFocoEn({ y: 200, alto: 48 });

    await elTecladoSale();

    expect(desplazar).not.toHaveBeenCalled();
  });

  test('UX-01 — con el teclado abierto, cuando el desplazamiento se achica para dejarle lugar, vuelve a llevar el campo encima; sin teclado, no', async () => {
    const desplazar = espiarElDesplazamiento();
    await render(
      <Pantalla desplazable>
        <Text>Formulario</Text>
      </Pantalla>,
    );
    const alto = (valor: number) => ({ nativeEvent: { layout: { x: 0, y: 0, width: 400, height: valor } } });
    campoConFocoEn(CAMPO);
    await elTecladoSale();
    desplazar.mockClear();

    await fireEvent(screen.getByTestId('desplazamiento'), 'layout', alto(400));
    expect(desplazar).toHaveBeenCalledTimes(1);

    await elTecladoSeVa();
    desplazar.mockClear();
    await fireEvent(screen.getByTestId('desplazamiento'), 'layout', alto(800));
    expect(desplazar).not.toHaveBeenCalled();
  });

  test('UX-01 — sin campo con el foco no mueve nada, y la pantalla que no se desplaza no escucha al teclado', async () => {
    const desplazar = espiarElDesplazamiento();
    const escuchar = jest.spyOn(DeviceEventEmitter, 'addListener');
    await render(
      <Pantalla>
        <Text>Sin campos</Text>
      </Pantalla>,
    );
    expect(escuchar.mock.calls.map(([evento]) => evento)).not.toContain('keyboardDidShow');

    await render(
      <Pantalla desplazable>
        <Text>Formulario</Text>
      </Pantalla>,
    );
    jest.spyOn(TextInput.State, 'currentlyFocusedInput').mockReturnValue(undefined);
    await elTecladoSale();

    expect(desplazar).not.toHaveBeenCalled();
  });

  // La dirección nueva lleva la vista al primer campo con error con esta ref (C-295).
  test('UX-01 — la pantalla sigue dando su desplazamiento a quien lo pide', async () => {
    const desplazamiento = createRef<ComponentRef<typeof ScrollView>>();

    await render(
      <Pantalla desplazable desplazamiento={desplazamiento}>
        <Text>Formulario</Text>
      </Pantalla>,
    );

    expect(desplazamiento.current).not.toBeNull();
    expect(typeof desplazamiento.current?.scrollTo).toBe('function');
  });
});
