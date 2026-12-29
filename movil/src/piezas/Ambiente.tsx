// La luz de fondo de una pantalla (base-E14; C-362): los colores de ilustración de la marca, muy difusos, sobre el fondo.
// Con un tono, como el color del estado del pedido, la luz de arriba lo toma. Es adorno: cubre toda la pantalla, detrás de
// todo, no recibe toques y el lector de pantalla no la lee. Se pinta con los degradados de React Native, sin librería
// (ADR-0013, adenda del 2026-12-29).
import { StyleSheet, View } from 'react-native';

import { color } from '../tema/theme';

const { ilustracion_fondo: CIELO, ilustracion_acento: SOL } = color.semantico;

// Cada mancha: su color al centro, y hasta dónde llega antes de desvanecerse.
function mancha(tono: string, opacidad: string, tamano: string, lugar: string): string {
  return `radial-gradient(ellipse ${tamano} at ${lugar}, ${tono}${opacidad} 0%, ${tono}00 100%)`;
}

const DE_LA_MARCA = [mancha(CIELO, 'E6', '85% 38%', '0% 58%'), mancha(SOL, '66', '80% 34%', '100% 86%')].join(', ');

export function Ambiente({ tono }: { tono?: string }) {
  const luz = tono
    ? [mancha(tono, '38', '95% 36%', '92% 8%'), mancha(CIELO, 'E6', '85% 34%', '0% 88%'), mancha(SOL, '4D', '70% 30%', '100% 62%')].join(', ')
    : DE_LA_MARCA;
  return (
    <View
      testID="luz"
      pointerEvents="none"
      accessibilityElementsHidden
      importantForAccessibility="no-hide-descendants"
      style={[estilos.luz, { backgroundImage: luz }]}
    />
  );
}

const estilos = StyleSheet.create({
  luz: {
    position: 'absolute',
    top: 0,
    right: 0,
    bottom: 0,
    left: 0,
  },
});
