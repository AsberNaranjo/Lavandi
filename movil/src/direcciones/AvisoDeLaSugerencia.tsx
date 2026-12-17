// Lo que se dice de la sugerencia en la dirección nueva (C-291; direcciones-E25): que se está buscando, o que se llenó
// lo que se encontró y hay que revisarlo, con la atribución de los datos según su fuente. Si no llenó nada, no dice
// nada: la persona escribe (direcciones-E27). Se anuncia sin mover el foco.
import { ActivityIndicator, Linking, StyleSheet, Text, View } from 'react-native';

import { Enlace } from '../piezas/Enlace';
import { letra } from '../tema/letra';
import { color, espaciado, tipografia } from '../tema/theme';
import type { Captura } from './captura';
import { ATRIBUCION_DE_LA_SUGERENCIA, TEXTOS_DE_DIRECCIONES } from './textos';

interface Propiedades {
  buscando: boolean;
  /** Lo que llenó la última sugerencia; null si no llenó nada. */
  sugerida: Captura['sugerida'];
  /** Lo que se dice mientras se busca. */
  textoAlBuscar: string;
}

export function AvisoDeLaSugerencia({ buscando, sugerida, textoAlBuscar }: Propiedades) {
  if (buscando) {
    return (
      <View style={estilos.fila} testID="aviso-de-la-sugerencia">
        <ActivityIndicator color={color.semantico.accion} />
        <Text accessibilityLiveRegion="polite" style={[estilos.texto, letra('cuerpo', 'regular')]}>
          {textoAlBuscar}
        </Text>
      </View>
    );
  }
  if (!sugerida) {
    return null;
  }
  const atribucion = ATRIBUCION_DE_LA_SUGERENCIA[sugerida.fuente];
  return (
    <View style={estilos.aviso} testID="aviso-de-la-sugerencia">
      <Text accessibilityLiveRegion="polite" style={[estilos.texto, letra('cuerpo', 'regular')]}>
        {TEXTOS_DE_DIRECCIONES.llenamosLoQueEncontramos}
      </Text>
      {atribucion?.enlace ? (
        <Enlace
          texto={atribucion.texto}
          alTocar={() => {
            Linking.openURL(atribucion.enlace as string).catch(() => undefined);
          }}
          menor
        />
      ) : atribucion ? (
        <Text style={[estilos.texto, letra('cuerpo', 'regular')]}>{atribucion.texto}</Text>
      ) : null}
    </View>
  );
}

const estilos = StyleSheet.create({
  fila: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: espaciado[2],
  },
  aviso: {
    gap: espaciado[1],
  },
  texto: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.menor,
  },
});
