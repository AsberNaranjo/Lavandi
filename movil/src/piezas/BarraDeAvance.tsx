// La barra de avance del pedido, del seguimiento (estados-E33), de la lista "Mis pedidos" (historial-E24) y de la
// pantalla principal (cercanas-E28): un tramo por estado, verde si está cumplido, con el color del estado si es el actual y gris si
// está pendiente, con su nombre debajo y la palomita en los cumplidos (estados-E33). Repite la lista, así que el lector
// de pantalla no la lee.
import { StyleSheet, Text, View } from 'react-native';

import type { PasoALaVista, Situacion } from '../estados/seguimiento';
import { letra } from '../tema/letra';
import { color, espaciado, radio, tipografia } from '../tema/theme';
import { colorDelEstado } from './InsigniaDeEstado';

export function BarraDeAvance({ pasos }: { pasos: readonly PasoALaVista[] }) {
  return (
    <View
      testID="barra"
      style={estilos.barra}
      accessibilityElementsHidden
      importantForAccessibility="no-hide-descendants"
    >
      {pasos.map(({ codigo, nombre, situacion }) => (
        <View key={codigo} style={estilos.columnaDeLaBarra}>
          <View testID={`tramo-${codigo}`} style={[estilos.tramo, { backgroundColor: colorDelTramo(codigo, situacion) }]} />
          <Text style={[estilos.palomitaDeLaBarra, letra('cuerpo', 'fuerte')]}>{situacion === 'cumplido' ? '✓' : ' '}</Text>
          <Text
            numberOfLines={2}
            style={[estilos.nombreDelTramo, situacion === 'actual' ? letra('cuerpo', 'fuerte') : letra('cuerpo', 'regular')]}
          >
            {nombre}
          </Text>
        </View>
      ))}
    </View>
  );
}

function colorDelTramo(codigo: string, situacion: Situacion): string {
  switch (situacion) {
    case 'cumplido':
      return color.estado.exito;
    case 'actual':
      return colorDelEstado(codigo);
    case 'pendiente':
      return color.semantico.borde;
  }
}

const estilos = StyleSheet.create({
  barra: {
    flexDirection: 'row',
    gap: espaciado[1],
  },
  columnaDeLaBarra: {
    flex: 1,
    alignItems: 'center',
  },
  tramo: {
    alignSelf: 'stretch',
    height: espaciado[1],
    borderRadius: radio.pildora,
  },
  palomitaDeLaBarra: {
    color: color.estado.exito,
    fontSize: tipografia.escala.micro,
    lineHeight: tipografia.escala.micro * tipografia.interlineado.apretado,
    marginTop: espaciado[1],
  },
  nombreDelTramo: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.micro,
    lineHeight: tipografia.escala.micro * tipografia.interlineado.apretado,
    textAlign: 'center',
  },
});
