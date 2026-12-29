// El ojo del campo de contraseña (registro-E37; C-321), dibujado con vistas: la app no lleva librería de íconos. Un
// cuadrado con dos esquinas opuestas redondas, girado, da la forma del ojo; el círculo es la pupila. Tachado, la
// contraseña está a la vista y tocarlo la oculta. Es un dibujo: lo que hace lo dice el botón que lo lleva.
import { StyleSheet, View } from 'react-native';

import { color, grosor } from '../tema/theme';

const LADO = 18;
const PUPILA = 8;

export function Ojo({ tachado }: { tachado: boolean }) {
  return (
    <View style={estilos.lugar}>
      <View style={estilos.contorno} />
      <View style={estilos.pupila} />
      {tachado ? <View style={estilos.raya} /> : null}
    </View>
  );
}

const estilos = StyleSheet.create({
  lugar: {
    width: LADO * 1.5,
    height: LADO * 1.5,
    alignItems: 'center',
    justifyContent: 'center',
  },
  contorno: {
    position: 'absolute',
    width: LADO,
    height: LADO,
    borderWidth: grosor.foco - 1,
    borderColor: color.semantico.texto_suave,
    borderTopLeftRadius: LADO * 0.8,
    borderBottomRightRadius: LADO * 0.8,
    transform: [{ rotate: '45deg' }],
  },
  pupila: {
    width: PUPILA,
    height: PUPILA,
    borderRadius: PUPILA / 2,
    backgroundColor: color.semantico.texto_suave,
  },
  raya: {
    position: 'absolute',
    width: LADO * 1.5,
    height: grosor.foco - 1,
    backgroundColor: color.semantico.texto_suave,
    transform: [{ rotate: '-45deg' }],
  },
});
