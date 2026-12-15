// La pantalla de arranque (C-294): el logotipo de la app sobre el fondo del tema, también con el teléfono en modo
// oscuro. Que se vea así se revisa en el teléfono con un APK; aquí, que la configuración de Expo lo pida.
import { existsSync } from 'node:fs';
import path from 'node:path';

import { color } from '../../src/tema/theme';
import { configuracionDeExpo, entornoMinimo, RAIZ } from '../apoyo/configuracion';

interface OpcionesDeArranque {
  image?: string;
  backgroundColor?: string;
  dark?: { image?: string; backgroundColor?: string };
}

function opcionesDeArranque(): OpcionesDeArranque | undefined {
  const configuracion = configuracionDeExpo(entornoMinimo('arranque'));
  const complemento = configuracion.plugins?.find(
    (entrada): entrada is [string, unknown] => Array.isArray(entrada) && entrada[0] === 'expo-splash-screen',
  );
  return complemento?.[1] as OpcionesDeArranque | undefined;
}

describe('la pantalla de arranque', () => {
  test('lleva el logotipo de la app, el de assets/marca, sobre el fondo del tema, también en modo oscuro', () => {
    const opciones = opcionesDeArranque();

    expect(opciones).toBeDefined();
    expect(opciones?.image).toBe('./assets/marca/logotipo.png');
    expect(existsSync(path.join(RAIZ, 'assets', 'marca', 'logotipo.png'))).toBe(true);
    expect(opciones?.backgroundColor).toBe(color.semantico.fondo);
    expect(opciones?.dark).toEqual({ image: opciones?.image, backgroundColor: color.semantico.fondo });
  });
});
