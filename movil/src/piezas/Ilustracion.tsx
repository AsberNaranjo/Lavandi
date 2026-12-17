// Una ilustración decorativa: ocupa el espacio libre de la pantalla sin deformarse, y los lectores de pantalla la
// saltan porque el texto de al lado ya dice lo que importa. Es una imagen o, mientras no llegan las de EL CLIENTE
// (DD-081), uno de los dibujos hechos con los tokens (src/bienvenida/Dibujo.tsx).
import { Image, StyleSheet } from 'react-native';

import { Dibujo } from '../bienvenida/Dibujo';
import type { DibujoProvisional, IlustracionDeContenido } from '../contenido/bienvenida';

function esDibujo(fuente: IlustracionDeContenido): fuente is DibujoProvisional {
  return typeof fuente === 'object' && fuente !== null && !Array.isArray(fuente) && 'dibujo' in fuente;
}

export function Ilustracion({ fuente }: { fuente: IlustracionDeContenido }) {
  if (esDibujo(fuente)) {
    return <Dibujo nombre={fuente.dibujo} />;
  }
  return (
    <Image
      source={fuente}
      resizeMode="contain"
      style={estilos.ilustracion}
      testID="ilustracion"
      accessible={false}
      accessibilityElementsHidden
      importantForAccessibility="no-hide-descendants"
    />
  );
}

const estilos = StyleSheet.create({
  ilustracion: {
    flex: 1,
    width: '100%',
  },
});
