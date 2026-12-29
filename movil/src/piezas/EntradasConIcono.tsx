// Una entrada a otra pantalla del módulo, con su ícono arriba y su nombre abajo (C-323): "Historial de pedidos",
// "Estadísticas"… Van en pares, a la mitad del ancho; en tableta, las cuatro en una línea. Es un enlace, como el que
// reemplaza.
import { Pressable, StyleSheet, Text, View } from 'react-native';

import { usePantallaAncha } from '../tema/ancho';
import { letra } from '../tema/letra';
import { color, elevacion, espaciado, grosor, radio, tipografia } from '../tema/theme';
import { Medallon, type NombreDeIcono } from './Icono';

export interface Entrada {
  texto: string;
  icono: NombreDeIcono;
  alTocar: () => void;
}

export function EntradasConIcono({ entradas }: { entradas: readonly Entrada[] }) {
  const ancha = usePantallaAncha();
  return (
    <View style={estilos.entradas}>
      {entradas.map(({ texto, icono, alTocar }) => (
        <Pressable
          key={texto}
          role="link"
          accessibilityLabel={texto}
          onPress={alTocar}
          style={({ pressed }) => [
            estilos.entrada,
            { flexBasis: ancha ? '22%' : '45%' },
            pressed ? estilos.presionada : null,
          ]}
        >
          <Medallon nombre={icono} />
          <Text style={[estilos.texto, letra('cuerpo', 'semifuerte')]}>{texto}</Text>
        </Pressable>
      ))}
    </View>
  );
}

const estilos = StyleSheet.create({
  entradas: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: espaciado[3],
  },
  entrada: {
    flexGrow: 1,
    alignItems: 'center',
    gap: espaciado[2],
    padding: espaciado[3],
    borderWidth: grosor.control,
    borderColor: color.semantico.borde,
    borderRadius: radio.grande,
    backgroundColor: color.semantico.superficie,
    boxShadow: elevacion[1],
  },
  presionada: {
    backgroundColor: color.semantico.superficie_hundida,
  },
  texto: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.menor,
    textAlign: 'center',
  },
});
