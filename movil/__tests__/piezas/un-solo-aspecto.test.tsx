// base-E16 (openspec/changes/base-tecnica; C-362): el mismo aspecto en toda la app. La luz de fondo va en todas las
// pantallas y las tarjetas salen de un solo estilo; en los módulos de la lavandería y del repartidor, la cabeza lleva el
// logotipo oficial y los accesos caben en una línea, para que los pedidos se vean sin recorrer la pantalla.
import { render, screen, userEvent, within } from '@testing-library/react-native';
import { readdirSync, readFileSync } from 'fs';
import { join } from 'path';
import { Dimensions, Platform, StyleSheet, Text, View } from 'react-native';

import { MosaicoDeSecciones } from '../../src/administracion/tablero/MosaicoDeSecciones';
import { LOGOTIPO_HORIZONTAL } from '../../src/contenido/logotipo';
import { BarraDeAvance } from '../../src/piezas/BarraDeAvance';
import { CabezaDelModulo } from '../../src/piezas/CabezaDelModulo';
import { EntradasConIcono } from '../../src/piezas/EntradasConIcono';
import { Interruptor } from '../../src/piezas/Interruptor';
import { Pantalla } from '../../src/piezas/Pantalla';
import { TARJETA } from '../../src/piezas/tarjeta';
import { color, elevacion, radio } from '../../src/tema/theme';

const OCULTOS = { includeHiddenElements: true };

const ENTRADAS = ['Historial de pedidos', 'Estadísticas', 'Perfil y horarios', 'Mis repartidores'].map((texto) => ({
  texto,
  icono: 'historial' as const,
  alTocar: jest.fn(),
}));

const VENTANA_ORIGINAL = Dimensions.get('window');
const NOMBRE_ORIGINAL = process.env.EXPO_PUBLIC_NOMBRE_APP;

function conLaLetra(fontScale: number) {
  const ventana = { width: 390, height: 844, scale: 3, fontScale };
  Dimensions.set({ window: ventana, screen: ventana });
}

function archivos(carpeta: string): string[] {
  return readdirSync(carpeta, { withFileTypes: true }).flatMap((entrada) =>
    entrada.isDirectory() ? archivos(join(carpeta, entrada.name)) : [join(carpeta, entrada.name)],
  );
}

describe('base-E16: un solo aspecto en toda la app', () => {
  beforeEach(() => {
    process.env.EXPO_PUBLIC_NOMBRE_APP = 'Nombre de prueba';
  });
  afterEach(() => {
    process.env.EXPO_PUBLIC_NOMBRE_APP = NOMBRE_ORIGINAL;
    Dimensions.set({ window: VENTANA_ORIGINAL, screen: VENTANA_ORIGINAL });
  });

  test('base-E16 — toda pantalla lleva la luz de fondo sin pedirla; la que pide otra cosa, la pone en su lugar', async () => {
    const { rerender } = await render(
      <Pantalla>
        <Text>Contenido</Text>
      </Pantalla>,
    );
    expect(screen.getAllByTestId('luz', OCULTOS)).toHaveLength(1);

    await rerender(
      <Pantalla fondo={<View testID="foto" />}>
        <Text>Contenido</Text>
      </Pantalla>,
    );
    expect(screen.getByTestId('foto')).toBeTruthy();
    expect(screen.queryByTestId('luz', OCULTOS)).toBeNull();
  });

  test('base-E16 — la tarjeta es translúcida, con esquinas amplias y sombra suave, sin contorno gris', () => {
    expect(TARJETA).toMatchObject({
      backgroundColor: color.translucido.panel,
      borderColor: color.translucido.borde,
      borderRadius: radio.tarjeta,
      boxShadow: elevacion[2],
    });
  });

  test('base-E16 — ninguna pantalla ni pieza escribe a mano la tarjeta de antes', () => {
    const DE_ANTES = /borderColor: color\.semantico\.borde,\s+borderRadius: radio\.\w+,\s+backgroundColor: color\.semantico\.superficie,/;
    const raiz = join(__dirname, '..', '..');
    const conLaDeAntes = [...archivos(join(raiz, 'src')), ...archivos(join(raiz, 'app'))]
      .filter((ruta) => ruta.endsWith('.tsx') && DE_ANTES.test(readFileSync(ruta, 'utf8')))
      .map((ruta) => ruta.slice(raiz.length + 1).replace(/\\/g, '/'));

    // No son tarjetas: el botón de cada día del horario y el letrero sobre la foto.
    expect(conLaDeAntes).toEqual(['src/alta-lavanderias/FormularioDeLaLavanderia.tsx', 'src/piezas/FotoPrincipal.tsx']);
  });

  test('base-E16 — ningún campo de un formulario queda suelto sobre la luz: va en un Grupo, un Panel o una tarjeta', () => {
    const raiz = join(__dirname, '..', '..');
    const sueltos = [...archivos(join(raiz, 'src')), ...archivos(join(raiz, 'app'))]
      .filter((ruta) => ruta.endsWith('.tsx'))
      .filter((ruta) => {
        const codigo = readFileSync(ruta, 'utf8');
        return /<(CampoDeTexto|CampoDeFoto|CampoDeFotos)\b/.test(codigo) && !/<(Grupo|Panel)\b|TARJETA/.test(codigo);
      })
      .map((ruta) => ruta.slice(raiz.length + 1).replace(/\\/g, '/'));

    // No van sueltos: están dentro de la tarjeta de quien los usa (la descarga y el territorio) o en su hoja (el rango).
    expect(sueltos).toEqual([
      'src/administracion/descargas/PedirDescarga.tsx',
      'src/administracion/rango/HojaDelRango.tsx',
      'src/direcciones/CamposDelTerritorio.tsx',
    ]);
  });

  test('base-E16 — en Android, el interruptor encendido se distingue sobre la tarjeta blanca', async () => {
    const sistema = jest.replaceProperty(Platform, 'OS', 'android');
    try {
      await render(<Interruptor etiqueta="Abro este día" valor alCambiar={() => {}} />);
      // En la prueba, RN dibuja el interruptor de iOS: thumbTintColor es su nombre para el color de la bolita.
      expect(screen.getByRole('switch', { name: 'Abro este día' })).toHaveProp('thumbTintColor', color.semantico.accion);
    } finally {
      sistema.restore();
    }
  });

  test('base-E16 — en la barra de avance, el nombre del estado va en una línea y no se parte a media palabra', async () => {
    await render(<BarraDeAvance pasos={[{ codigo: 'recolectado', nombre: 'Recolectado', situacion: 'actual', hora: null }]} />);

    expect(screen.getByText('Recolectado', OCULTOS)).toHaveProp('numberOfLines', 1);
    expect(screen.getByText('Recolectado', OCULTOS)).toHaveProp('adjustsFontSizeToFit', true);
  });

  test('base-E16 — en el tablero, la tarjeta que va sola mide lo mismo que las de su columna', async () => {
    await render(<MosaicoDeSecciones grupos={[{ titulo: 'Gestión', secciones: ['reportes'] }]} renglones={{}} alAbrir={() => {}} />);

    const hueco = StyleSheet.flatten(screen.getByTestId('hueco').props.style);
    const tarjeta = StyleSheet.flatten(screen.getByTestId('seccion-reportes').props.style);
    expect(hueco.paddingLeft + hueco.paddingRight).toBe(
      tarjeta.paddingLeft + tarjeta.paddingRight + 2 * tarjeta.borderWidth,
    );
  });

  test('base-E16 — la cabeza del módulo lleva el logotipo oficial, y el encabezado es el título', async () => {
    await render(<CabezaDelModulo modulo="Lavandería" titulo="Pedidos activos" />);

    expect(screen.getByTestId('logotipo-horizontal')).toHaveProp('source', LOGOTIPO_HORIZONTAL);
    expect(screen.getByRole('image', { name: 'Nombre de prueba' })).toBeOnTheScreen();
    expect(screen.getAllByRole('header')).toHaveLength(1);
    expect(screen.getByRole('header', { name: 'Pedidos activos' })).toBeOnTheScreen();
    expect(screen.getByText('Lavandería')).toBeOnTheScreen();
  });

  test('base-E16 — los cuatro accesos van en una línea y cada uno abre lo suyo', async () => {
    conLaLetra(1);
    const usuario = userEvent.setup();
    await render(<EntradasConIcono entradas={ENTRADAS} />);

    const panel = within(screen.getByTestId('entradas-del-modulo'));
    ENTRADAS.forEach(({ texto }) => expect(panel.getByRole('link', { name: texto })).toHaveStyle({ width: '25%' }));
    await usuario.press(panel.getByRole('link', { name: 'Mis repartidores' }));
    expect(ENTRADAS[3].alTocar).toHaveBeenCalledTimes(1);
  });

  test('base-E16 — con la letra del teléfono en grande, van de dos en dos', async () => {
    conLaLetra(1.3);
    await render(<EntradasConIcono entradas={ENTRADAS} />);

    ENTRADAS.forEach(({ texto }) => expect(screen.getByRole('link', { name: texto })).toHaveStyle({ width: '50%' }));
  });
});
