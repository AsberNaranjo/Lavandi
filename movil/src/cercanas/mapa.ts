// Qué mapa monta la app (ADR-0009 y su adenda del 2026-12-14). Se decide aquí y en ningún otro lugar:
//
// - en iPhone, el nativo: el de Apple, que no lleva llave;
// - en Android con la llave de Google Maps en la compilación, el nativo: el de Google;
// - en Android sin la llave, el alterno (src/mapa-alterno/), mientras la llave no exista (C-290).
//
// El SDK de Google Maps cierra la app al crear el mapa si el manifiesto no trae la llave: app.config.ts deja en extra si
// la compilación la trae (la llave sale del entorno, ADR-0012). Con la llave, Android vuelve solo al de Google, sin tocar
// código. La compilación para la aceptación lleva la llave (RN-29).
import Constants from 'expo-constants';
import { Platform } from 'react-native';

/** nativo: el de cada plataforma, Apple en iPhone y Google en Android; alterno: el de Android sin la llave. */
export type MapaDeLaApp = 'nativo' | 'alterno';

export function mapaDeLaApp(): MapaDeLaApp {
  if (Platform.OS !== 'android') {
    return 'nativo';
  }
  return Constants.expoConfig?.extra?.mapaDeGoogleEnAndroid === true ? 'nativo' : 'alterno';
}
