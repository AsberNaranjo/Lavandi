// Spec: openspec/changes/administracion-en-la-app/specs/administracion-en-la-app/spec.md, requisito "Monitoreo de los
// pedidos activos en la app": administracion-app-E30 (el mapa de cada teléfono), con la composición de P7-10 de la
// Propuesta 7 (administracion-app-E80). Tareas 10.2 y 24.10 de openspec/changes/administracion-en-la-app/tasks.md.
//
// El contrato pide los mapas de Google en Android y los de Apple en iPhone (NSV-2026-001-v8.pdf:19:ANEXO A, Sección
// A.3, Servicios externos). Cómo, lo decide ADR-0009 (decisión 1) y lo aplica a la administración ADR-0022 (decisión
// 13): react-native-maps sin provider, que da cada uno el suyo. Sin la llave de Android en la compilación, el SDK de
// Google cierra la app al crear el mapa: mientras la llave no exista (C-290), la pantalla monta el alterno (ADR-0009,
// adenda del 2026-12-14; src/cercanas/mapa.ts), con los mismos marcadores, y el resumen y el horario siguen. Su WebView
// es la simulación de __mocks__/react-native-webview.tsx.
//
// Se abre la app real, con las rutas de movil/app/ (ADR-0017), en iPhone y en Android, con el servidor simulado de la
// administración (__tests__/apoyo/administracion.ts) y el monitoreo del contrato de MonitoreoController
// (__tests__/apoyo/administracion/monitoreo.ts). El mapa es la simulación de __mocks__/react-native-maps.tsx: que en
// iPhone se vea el de Apple y en Android el de Google se prueba en un teléfono real.
import { readFileSync } from 'node:fs';
import path from 'node:path';

import Constants from 'expo-constants';
import { act, fireEvent, screen, within } from 'expo-router/testing-library';
import * as WebView from 'react-native-webview';

import { mapaDeLaApp } from '../../src/cercanas/mapa';
import {
  abrirLaAppConLaAdministracion,
  PLATAFORMAS,
  usarElServidorDeLaAdministracion,
  type Plataforma,
} from '../apoyo/administracion';
import { CONFIRMADO, EN_PROCESO, RUTA_DEL_MONITOREO, usarElMonitoreo } from '../apoyo/administracion/monitoreo';

// La primera pantalla tarda más mientras Jest prepara el entorno.
jest.setTimeout(60_000);

const servidor = usarElServidorDeLaAdministracion('administracion-mapa-del-monitoreo');
usarElMonitoreo(servidor);

const RAIZ = path.resolve(__dirname, '..', '..');

// La simulación del WebView del mapa alterno, la misma instancia que importa la app.
const webView = WebView as unknown as typeof import('../../__mocks__/react-native-webview');

// Lo que app.config.ts le dice a la app sobre la compilación: si trae la llave de Google Maps para Android. En Jest,
// Constants.expoConfig es un objeto vacío que se puede completar.
const configuracionDeLaApp = Constants.expoConfig as { extra?: Record<string, unknown> };
function compilacionConLlave(trae: boolean) {
  configuracionDeLaApp.extra = { mapaDeGoogleEnAndroid: trae };
}

beforeEach(() => {
  webView.__reiniciar();
});

afterEach(() => {
  delete configuracionDeLaApp.extra;
});

async function abrirElMonitoreo(plataforma: Plataforma) {
  await abrirLaAppConLaAdministracion(plataforma, RUTA_DEL_MONITOREO);
  await screen.findByTestId(`pedido-${EN_PROCESO.id_publico}`);
}

describe('administracion-app-E30: el mapa de cada teléfono', () => {
  test.each(PLATAFORMAS)(
    'administracion-app-E30 — (%s) con pedidos activos, el mapa se monta sin provider, así que cada teléfono usa el suyo: Apple en iPhone y Google en Android',
    async (plataforma) => {
      compilacionConLlave(true);

      await abrirElMonitoreo(plataforma);

      const mapa = screen.getByTestId('mapa');
      expect(mapa.props).not.toHaveProperty('provider');
      expect(within(mapa).getAllByTestId(/^marcador-/)).toHaveLength(3);
      expect(screen.queryByTestId('mapa-no-disponible')).not.toBeOnTheScreen();
    },
  );

  test('administracion-app-E30 — en iPhone el mapa no depende de la llave de Google', async () => {
    compilacionConLlave(false);

    await abrirElMonitoreo('ios');

    expect(screen.getByTestId('mapa')).toBeOnTheScreen();
    expect(screen.queryByTestId('mapa-no-disponible')).not.toBeOnTheScreen();
  });

  // Mientras la llave no exista (C-290), el mapa es el alterno (ADR-0009, adenda del 2026-12-14), con los mismos
  // marcadores. La compilación para la aceptación lleva la llave (RN-29).
  test('administracion-app-E30 — en una compilación de Android sin la llave, el mapa es el alterno, con un marcador por recolección y por entrega, su letra y su leyenda, y el resumen y el horario siguen', async () => {
    compilacionConLlave(false);

    await abrirElMonitoreo('android');

    expect(mapaDeLaApp()).toBe('alterno');
    const mapa = screen.getByTestId('mapa');
    expect(mapa.props.source.html).toContain('leaflet');
    expect(mapa.props.accessibilityLabel).toBe('Mapa con los pedidos activos: R en la recolección y E en la entrega');
    expect(screen.queryByTestId('mapa-no-disponible')).not.toBeOnTheScreen();
    expect(screen.getByText('R: recolección · E: entrega en otra dirección')).toBeOnTheScreen();

    // La página avisa que está lista: recibe los marcadores y se encuadra una vez en ellos.
    await act(async () => {
      fireEvent(mapa, 'message', { nativeEvent: { data: JSON.stringify({ tipo: 'listo' }) } });
    });
    const inyectado = webView.__referenciaDelWebView.injectJavaScript.mock.calls.map(([codigo]: [string]) => codigo);
    const poner = inyectado.find((codigo) => codigo.includes('__mapa.poner('));
    const figuras = JSON.parse(poner!.slice(poner!.indexOf('poner(') + 'poner('.length, poner!.lastIndexOf('); true;')));
    expect(figuras).toHaveLength(3);
    expect(figuras.map(({ letra, relleno }: { letra: string; relleno: string }) => `${letra}:${relleno}`).sort()).toEqual([
      'E:hueco',
      'R:lleno',
      'R:lleno',
    ]);
    expect(inyectado.filter((codigo) => codigo.includes('__mapa.encuadrar('))).toHaveLength(1);

    // Tocar un marcador dice su pedido arriba del mapa; tocar fuera lo deja de decir.
    const recoleccion = figuras.find(({ id }: { id: string }) => id === `${EN_PROCESO.id_publico}:recoleccion`);
    expect(recoleccion).toBeDefined();
    await act(async () => {
      fireEvent(mapa, 'message', { nativeEvent: { data: JSON.stringify({ tipo: 'tocado', id: recoleccion.id }) } });
    });
    expect(screen.getByTestId('marcador-elegido')).toHaveTextContent(new RegExp(EN_PROCESO.folio));
    await act(async () => {
      fireEvent(mapa, 'message', { nativeEvent: { data: JSON.stringify({ tipo: 'fuera' }) } });
    });
    expect(screen.queryByTestId('marcador-elegido')).not.toBeOnTheScreen();

    // El mapa va entre el resumen y el horario (administracion-app-E80, con la composición de P7-10 de la Propuesta 7).
    const enOrden = screen
      .getAllByTestId(/^(resumen-del-monitoreo|marco-del-mapa|horario)$/)
      .map((parte) => parte.props.testID as string);
    expect(enOrden).toEqual(['resumen-del-monitoreo', 'marco-del-mapa', 'horario']);
    // El resumen sigue, con cuántos hay, por estado y por plaza.
    expect(screen.getByLabelText('2 pedidos activos')).toBeOnTheScreen();
    expect(screen.getByTestId('por-estado')).toBeOnTheScreen();
    expect(screen.getByTestId('por-plaza')).toBeOnTheScreen();
    // El horario sigue, con los mismos pedidos.
    expect(screen.getByRole('header', { name: 'Recolecciones' })).toBeOnTheScreen();
    const horario = within(screen.getByTestId('horario'));
    expect(horario.getByTestId(`pedido-${EN_PROCESO.id_publico}`)).toBeOnTheScreen();
    expect(horario.getByTestId(`pedido-${CONFIRMADO.id_publico}`)).toBeOnTheScreen();
  });

  test('administracion-app-E30 — el código del monitoreo no elige proveedor del mapa', () => {
    const fijaProveedor = /\bprovider\s*[=:{]|PROVIDER_GOOGLE|PROVIDER_DEFAULT/;
    const archivos = [
      path.join(RAIZ, 'app', 'administracion', 'monitoreo.tsx'),
      path.join(RAIZ, 'src', 'administracion', 'monitoreo', 'MapaDelMonitoreo.tsx'),
    ];
    expect(archivos.filter((archivo) => fijaProveedor.test(readFileSync(archivo, 'utf8')))).toEqual([]);
  });
});
