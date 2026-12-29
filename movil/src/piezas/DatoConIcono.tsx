// Un renglón de una tarjeta con su ícono a la izquierda, como el reloj de la recolección y la playera del servicio en la
// imagen android.png de la Propuesta 04 (C-325).
import { StyleSheet, Text, View } from 'react-native';

import { letra } from '../tema/letra';
import { color, espaciado, tipografia } from '../tema/theme';
import { Icono, type NombreDeIcono } from './Icono';

export function DatoConIcono({ icono, texto, testID }: { icono: NombreDeIcono; texto: string; testID?: string }) {
  return (
    <View style={estilos.renglon}>
      <Icono nombre={icono} />
      <Text testID={testID} style={[estilos.texto, letra('cuerpo', 'regular')]}>
        {texto}
      </Text>
    </View>
  );
}

const estilos = StyleSheet.create({
  renglon: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: espaciado[2],
  },
  texto: {
    flex: 1,
    color: color.semantico.texto,
    fontSize: tipografia.escala.cuerpo,
    lineHeight: tipografia.escala.cuerpo * tipografia.interlineado.normal,
  },
});
