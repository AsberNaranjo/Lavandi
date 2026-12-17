// Simulación de react-native-webview para Jest: en las pruebas no hay WebView ni página, ni Leaflet ni teselas. El
// WebView se dibuja como View con las mismas propiedades, para que la prueba lea qué recibió: la página (source.html),
// lo que puede cargar (originWhitelist) y cómo se identifica (userAgent). Lo que la página le dice a la app se simula
// con fireEvent(webView, 'message', { nativeEvent: { data } }), y lo que la app le inyecta queda en
// __referenciaDelWebView.injectJavaScript, la misma para todos los WebView, que __reiniciar() deja sin llamadas. Jest la
// usa en todas las pruebas porque está en __mocks__/ junto a node_modules. Que el mapa alterno se vea y se mueva se
// prueba en un teléfono Android o en el emulador (ADR-0009, adenda del 2026-12-14).
import { useImperativeHandle, type Ref } from 'react';
import { View, type ViewProps } from 'react-native';

type Propiedades = ViewProps & Record<string, unknown>;

/** Lo que la app puede pedirle al WebView por su ref. */
export interface ReferenciaDelWebView {
  injectJavaScript: jest.Mock;
  reload: jest.Mock;
}

/** Solo para las pruebas: lo que la app le pidió al WebView por su ref. */
export const __referenciaDelWebView: ReferenciaDelWebView = {
  injectJavaScript: jest.fn(),
  reload: jest.fn(),
};

/** Solo para las pruebas: la ref del WebView sin llamadas guardadas. */
export function __reiniciar(): void {
  __referenciaDelWebView.injectJavaScript.mockClear();
  __referenciaDelWebView.reload.mockClear();
}

function WebView({ ref, ...propiedades }: Propiedades & { ref?: Ref<ReferenciaDelWebView> }) {
  useImperativeHandle(ref, () => __referenciaDelWebView, []);
  return <View {...propiedades} />;
}

export { WebView };
export default WebView;
