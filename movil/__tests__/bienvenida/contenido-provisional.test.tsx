// Spec: openspec/changes/bienvenida/specs/bienvenida/spec.md, escenario bienvenida-E07 (P11 de la auditoría del
// 2026-12-15; D1 de la prueba como cliente nuevo): mientras EL CLIENTE no entregue los textos y las imágenes (DD-081),
// la bienvenida no muestra texto de relleno y cada informativa lleva un dibujo distinto, hecho con los tokens. Se prueba
// con el archivo de contenido de verdad, no con uno de prueba.
import path from 'node:path';
import * as SecureStore from 'expo-secure-store';
import { renderRouter, screen, waitFor, within } from 'expo-router/testing-library';

import { contenidoDeBienvenida } from '../../src/contenido/bienvenida';

const APP = path.resolve(__dirname, '..', '..', 'app');

// El primer render carga expo-router y sus pantallas; con la caché de Babel vacía pasa de los 5 s por omisión.
jest.setTimeout(60_000);
// La simulación de __mocks__/expo-secure-store.ts, la misma instancia que importa la app.
const almacen = SecureStore as unknown as { __vaciar(): void };

const LINEA_DE_LA_MARCA = 'Con seguridad y puntualidad, de tu cel a tu closet.';

describe('bienvenida-E07: el contenido provisional no parece sin terminar', () => {
  const nombreOriginal = process.env.EXPO_PUBLIC_NOMBRE_APP;

  beforeEach(() => {
    almacen.__vaciar();
    process.env.EXPO_PUBLIC_NOMBRE_APP = 'Nombre de prueba contenido';
  });

  afterEach(() => {
    if (nombreOriginal === undefined) {
      delete process.env.EXPO_PUBLIC_NOMBRE_APP;
    } else {
      process.env.EXPO_PUBLIC_NOMBRE_APP = nombreOriginal;
    }
  });

  test('bienvenida-E07 — el lema es la línea de la marca que dio EL CLIENTE (C-77 y C-99), no un texto de relleno', async () => {
    await renderRouter(APP, { initialUrl: '/bienvenida' });
    await waitFor(() => expect(screen).toHavePathname('/bienvenida'));

    expect(screen.getByText(LINEA_DE_LA_MARCA)).toBeOnTheScreen();
    expect(screen.queryByText(/Aquí va/)).not.toBeOnTheScreen();
  });

  test.each([
    ['/informativa/1', 'informativa-1', 'dibujo-pedir'],
    ['/informativa/2', 'informativa-2', 'dibujo-recoger'],
    ['/informativa/3', 'informativa-3', 'dibujo-seguir'],
  ])('bienvenida-E07 — %s lleva su propio dibujo, que el lector de pantalla salta', async (ruta, pantalla, dibujo) => {
    await renderRouter(APP, { initialUrl: ruta });
    await waitFor(() => expect(screen).toHavePathname(ruta));

    const enLaPantalla = within(screen.getByTestId(pantalla));
    const figura = enLaPantalla.getByTestId(dibujo, { includeHiddenElements: true });
    expect(figura.props.accessibilityElementsHidden).toBe(true);
    expect(figura.props.importantForAccessibility).toBe('no-hide-descendants');
    // Sin la imagen neutra de la plantilla, que era la misma en las tres.
    expect(enLaPantalla.queryByTestId('ilustracion', { includeHiddenElements: true })).not.toBeOnTheScreen();
  });

  test('bienvenida-E07 — cada informativa tiene un dibujo distinto', () => {
    const dibujos = contenidoDeBienvenida.informativas.map(({ ilustracion }) =>
      typeof ilustracion === 'object' && ilustracion !== null && 'dibujo' in ilustracion ? ilustracion.dibujo : null,
    );

    expect(dibujos).toEqual(['pedir', 'recoger', 'seguir']);
  });
});
