// Una lectura que no llegó, con su salida (UX-02 de la reauditoría del 2026-12-08): el mensaje de error, como el de
// MensajeDeError, y debajo "Intentar de nuevo", que la vuelve a pedir. Antes solo lo tenían las cifras de los
// indicadores (TarjetaDeCifra) y el mapa alterno; la persona se quedaba con el error y tenía que salir de la pantalla.
// Sin texto no ocupa lugar, y sin alReintentar es solo el mensaje: así la entrada ofrece el botón nada más cuando no hubo
// conexión (registro-E38). Colores y medidas de theme.ts (ADR-0013).
import { StyleSheet, View } from 'react-native';

import { espaciado } from '../tema/theme';
import { Boton } from './Boton';
import { MensajeDeError } from './MensajeDeError';

/** El texto del botón, el mismo en toda la app. */
export const INTENTAR_DE_NUEVO = 'Intentar de nuevo';

interface Propiedades {
  /** Por qué no llegó: el mensaje de la falla. */
  texto?: string;
  /** Vuelve a pedir la lectura. */
  alReintentar?: () => void;
  testID?: string;
}

export function FallaConReintento({ texto, alReintentar, testID = 'falla-con-reintento' }: Propiedades) {
  if (!texto) {
    return null;
  }
  return (
    <View style={estilos.grupo} testID={testID}>
      <MensajeDeError texto={texto} />
      {alReintentar ? (
        <Boton variante="secundario" onPress={alReintentar}>
          {INTENTAR_DE_NUEVO}
        </Boton>
      ) : null}
    </View>
  );
}

const estilos = StyleSheet.create({
  grupo: {
    gap: espaciado[2],
  },
});
