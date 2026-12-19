// El pedido a un lado y lo que se hace con él al otro, en una tableta: se ve el pedido mientras se escribe el motivo del
// rechazo o se toman las fotos de la recolección (C-314 y C-318; pedidos-lavanderia-E20). En un celular van uno debajo
// del otro, como antes (pedidos-lavanderia-E21): la pieza devuelve los dos lados tal cual, y el espacio entre ellos es
// el del contenido de la pantalla.
import type { ReactNode } from 'react';
import { StyleSheet, View } from 'react-native';

import { usePantallaAncha } from '../tema/ancho';
import { espaciado } from '../tema/theme';

interface Propiedades {
  izquierda: ReactNode;
  derecha: ReactNode;
}

export function ParDeColumnas({ izquierda, derecha }: Propiedades) {
  const ancha = usePantallaAncha();
  if (!ancha) {
    return (
      <>
        {izquierda}
        {derecha}
      </>
    );
  }
  return (
    <View style={estilos.par} testID="par-de-columnas">
      <View style={estilos.columna} testID="columna-izquierda">
        {izquierda}
      </View>
      <View style={estilos.columna} testID="columna-derecha">
        {derecha}
      </View>
    </View>
  );
}

const estilos = StyleSheet.create({
  par: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: espaciado[5],
  },
  columna: {
    flex: 1,
    gap: espaciado[4],
  },
});
