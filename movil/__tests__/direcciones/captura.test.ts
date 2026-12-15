// Spec: openspec/changes/direcciones/specs/direcciones/spec.md, direcciones-E25, E27 y E28 (tarea 6.2). La regla con la
// que la sugerencia llena la dirección nueva, en src/direcciones/captura.ts: el pin manda, y lo que la persona corrige
// después de moverlo se respeta hasta que lo vuelva a mover (C-291).
import type { SugerenciaDeDireccion } from '../../src/direcciones/api';
import {
  CAPTURA_INICIAL,
  escribir,
  llenarConLaSugerencia,
  marcarEscrito,
  olvidarLoEscrito,
  type Captura,
} from '../../src/direcciones/captura';

const TORREON = { codigo: '05035', nombre: 'Torreón', estado: { codigo: '05', nombre: 'Coahuila de Zaragoza' } };

const SUGERENCIA: SugerenciaDeDireccion = {
  calle: 'Avenida de prueba',
  numero_exterior: '123',
  colonia: 'Colonia de prueba',
  codigo_postal: '27000',
  municipio: TORREON,
  latitud: null,
  longitud: null,
  fuente: 'openstreetmap',
};

const VACIA: SugerenciaDeDireccion = {
  calle: null,
  numero_exterior: null,
  colonia: null,
  codigo_postal: null,
  municipio: null,
  latitud: null,
  longitud: null,
  fuente: null,
};

describe('direcciones-E25: la sugerencia llena la dirección', () => {
  test('direcciones-E25 — llena la calle, el número, la colonia, el código postal y el municipio, y anota qué llenó y de dónde salió', () => {
    const llena = llenarConLaSugerencia(CAPTURA_INICIAL, SUGERENCIA);

    expect(llena.senas).toEqual({
      calle: 'Avenida de prueba',
      numero_exterior: '123',
      numero_interior: '',
      codigo_postal: '27000',
      colonia: 'Colonia de prueba',
      referencias: '',
    });
    expect(llena.municipio).toEqual({ codigo: '05035', texto: 'Torreón, Coahuila de Zaragoza', porLaApp: true });
    expect(llena.sugerida).toEqual({
      fuente: 'openstreetmap',
      campos: ['calle', 'numero_exterior', 'colonia', 'codigo_postal', 'municipio'],
    });
  });

  test('direcciones-E25 — si llena la colonia, quita la elegida de la lista anterior y la deja escrita', () => {
    const conLista: Captura = { ...CAPTURA_INICIAL, coloniaDeLaLista: '3', formaDeLaColonia: 'de-la-lista' };

    const llena = llenarConLaSugerencia(conLista, SUGERENCIA);

    expect(llena.coloniaDeLaLista).toBeNull();
    expect(llena.formaDeLaColonia).toBe('segun-lo-escrito');
  });
});

describe('direcciones-E27: una sugerencia vacía no cambia nada', () => {
  test('direcciones-E27 — sin fuente, todo se queda como estaba', () => {
    const escrita = escribir(CAPTURA_INICIAL, 'calle', 'Mi calle');

    expect(llenarConLaSugerencia(escrita, VACIA)).toBe(escrita);
  });
});

describe('direcciones-E28: el pin manda, y lo corregido después se respeta hasta moverlo', () => {
  test('direcciones-E28 — lo que la persona escribió o eligió después de mover el pin se queda; lo demás se llena', () => {
    let captura = escribir(CAPTURA_INICIAL, 'calle', 'Mi calle');
    captura = escribir(captura, 'numero_exterior', '');
    captura = marcarEscrito({ ...captura, municipio: { codigo: '10005', texto: 'Durango, Durango', porLaApp: false } }, 'municipio');

    const llena = llenarConLaSugerencia(captura, SUGERENCIA);

    expect(llena.senas.calle).toBe('Mi calle');
    // Lo borrado también es de la persona.
    expect(llena.senas.numero_exterior).toBe('');
    expect(llena.municipio?.codigo).toBe('10005');
    expect(llena.senas.colonia).toBe('Colonia de prueba');
    expect(llena.sugerida?.campos).toEqual(['colonia', 'codigo_postal']);
  });

  test('direcciones-E28 — al mover el pin, lo escrito se olvida y la sugerencia llena todo, también lo que trae vacío', () => {
    const corregida = escribir(llenarConLaSugerencia(CAPTURA_INICIAL, SUGERENCIA), 'calle', 'Mi calle');

    const otra = llenarConLaSugerencia(olvidarLoEscrito(corregida), {
      ...SUGERENCIA,
      calle: 'Otra calle',
      numero_exterior: null,
      municipio: null,
    });

    expect(otra.senas.calle).toBe('Otra calle');
    expect(otra.senas.numero_exterior).toBe('');
    expect(otra.municipio).toBeNull();
  });

  test('direcciones-E28 — el número interior y las referencias nunca se sugieren', () => {
    let captura = escribir(CAPTURA_INICIAL, 'numero_interior', '4');
    captura = olvidarLoEscrito(escribir(captura, 'referencias', 'Portón gris'));

    const llena = llenarConLaSugerencia(captura, SUGERENCIA);

    expect(llena.senas.numero_interior).toBe('4');
    expect(llena.senas.referencias).toBe('Portón gris');
  });
});
