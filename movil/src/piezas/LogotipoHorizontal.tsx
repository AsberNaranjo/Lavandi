// El logotipo horizontal, símbolo y palabra, de la bienvenida (bienvenida-E09; C-361 y C-362): la imagen oficial, a lo ancho
// de su panel y sin deformarse. Es el título de la pantalla: el lector de pantalla dice el nombre de la app que da la
// configuración (base-E09). Su archivo es de nombre neutro (../contenido/logotipo.ts, C-237).
import { Image, StyleSheet } from 'react-native';

import { nombreDeLaApp } from '../configuracion/entorno';
import { LOGOTIPO_HORIZONTAL, PROPORCION_DEL_HORIZONTAL } from '../contenido/logotipo';
import { espaciado } from '../tema/theme';

export function LogotipoHorizontal() {
  return (
    <Image
      source={LOGOTIPO_HORIZONTAL}
      resizeMode="contain"
      accessible
      accessibilityRole="header"
      accessibilityLabel={nombreDeLaApp()}
      testID="logotipo-horizontal"
      style={estilos.logotipo}
    />
  );
}

// Lo ancho, con el margen del panel de por medio en un teléfono angosto.
const ANCHO = 4 * espaciado[8];

const estilos = StyleSheet.create({
  logotipo: {
    alignSelf: 'flex-start',
    width: ANCHO,
    maxWidth: '100%',
    // Escrito, y no con aspectRatio: la imagen trae el alto de su archivo y ese ganaría.
    height: ANCHO / PROPORCION_DEL_HORIZONTAL,
  },
});
