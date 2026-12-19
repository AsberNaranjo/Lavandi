// Las tarjetas de una lista en dos columnas en una tableta, y una debajo de otra en un celular, como antes (C-314 y
// C-318; pedidos-lavanderia-E20 e historial-lavanderia-E09). Cada tarjeta es la misma del celular, a media pantalla.
// En un celular devuelve las tarjetas tal cual: el espacio entre ellas es el del contenido de la pantalla. Sin
// tarjetas, no ocupa lugar.
import { Children, isValidElement, type ReactNode } from 'react';
import { StyleSheet, View } from 'react-native';

import { usePantallaAncha } from '../tema/ancho';
import { espaciado } from '../tema/theme';

export function Rejilla({ children }: { children: ReactNode }) {
  const ancha = usePantallaAncha();
  const tarjetas = Children.toArray(children);
  if (tarjetas.length === 0) {
    return null;
  }
  if (!ancha) {
    return <>{tarjetas}</>;
  }
  return (
    <View style={estilos.rejilla} testID="rejilla">
      {tarjetas.map((tarjeta, indice) => (
        <View
          key={isValidElement(tarjeta) && tarjeta.key !== null ? tarjeta.key : indice}
          style={estilos.celda}
          testID="celda"
        >
          {tarjeta}
        </View>
      ))}
    </View>
  );
}

const estilos = StyleSheet.create({
  // La mitad del espacio entre columnas va a cada lado de la celda; el margen negativo alinea las orillas con el
  // contenido.
  rejilla: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    marginHorizontal: -espaciado[2],
    rowGap: espaciado[4],
  },
  celda: {
    width: '50%',
    paddingHorizontal: espaciado[2],
  },
});
