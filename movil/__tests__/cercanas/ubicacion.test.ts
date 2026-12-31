// Spec: openspec/changes/lavanderias-cercanas/specs/cercanas/spec.md, cercanas-E31. La lectura de la ubicación del
// teléfono (src/cercanas/ubicacion.ts) tiene un plazo: sin red y sin señal del GPS, Android no contesta ni falla, y la
// pantalla se quedaba en "Buscando lavanderías cercanas…" sin salida.
import * as Location from 'expo-location';

import { PLAZO_DE_LA_UBICACION_MS, ubicacionActual } from '../../src/cercanas/ubicacion';

const gps = Location as unknown as typeof import('../../__mocks__/expo-location');
const AQUI = { latitude: 25.5428, longitude: -103.4068 };

beforeEach(() => {
  jest.useFakeTimers();
  gps.__reiniciar();
  gps.__ubicacion(AQUI);
});

afterEach(() => {
  jest.useRealTimers();
});

describe('cercanas-E31: la ubicación del teléfono tiene un plazo', () => {
  test('cercanas-E31 — si el teléfono no contesta, se intenta con la otra precisión y luego sirve la última que recuerda', async () => {
    gps.__sinContestar(true);
    gps.__ultimaConocida(AQUI);

    const leida = ubicacionActual();
    await jest.advanceTimersByTimeAsync(2 * PLAZO_DE_LA_UBICACION_MS);

    await expect(leida).resolves.toEqual({ latitud: 25.5428, longitud: -103.4068 });
    expect(gps.getCurrentPositionAsync.mock.calls.map(([opciones]) => opciones?.accuracy)).toEqual([
      gps.Accuracy.Balanced,
      gps.Accuracy.High,
    ]);
  });

  test('cercanas-E31 — si tampoco recuerda ninguna, falla en vez de esperar para siempre', async () => {
    gps.__sinContestar(true);

    const falla = expect(ubicacionActual()).rejects.toThrow('Sin ubicación');
    await jest.advanceTimersByTimeAsync(2 * PLAZO_DE_LA_UBICACION_MS);

    await falla;
  });

  test('cercanas-E31 — si el teléfono contesta, no queda ningún plazo corriendo', async () => {
    await expect(ubicacionActual()).resolves.toEqual({ latitud: 25.5428, longitud: -103.4068 });

    expect(gps.getCurrentPositionAsync).toHaveBeenCalledTimes(1);
    expect(jest.getTimerCount()).toBe(0);
  });
});
