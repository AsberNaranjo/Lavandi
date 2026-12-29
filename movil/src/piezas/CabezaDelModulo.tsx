// Lo que abre la primera pantalla de un módulo, como en las imágenes de la Propuesta 04 (b03 y c02; C-325): el logotipo
// con el nombre de la app, el nombre del módulo y el título. El nombre de la app sale de la configuración (base-E09).
import { Image, StyleSheet, Text, View } from 'react-native';

import { nombreDeLaApp } from '../configuracion/entorno';
import { LOGOTIPO } from '../contenido/logotipo';
import { letra } from '../tema/letra';
import { color, espaciado, tipografia } from '../tema/theme';
import { Titulo } from './Titulo';

export function CabezaDelModulo({ modulo, titulo }: { modulo: string; titulo: string }) {
  return (
    <View style={estilos.cabeza}>
      <View style={estilos.marca}>
        <Image source={LOGOTIPO} resizeMode="contain" accessible={false} style={estilos.logotipo} />
        <Text style={[estilos.nombre, letra('titulares', 'fuerte')]}>{nombreDeLaApp()}</Text>
      </View>
      <Text style={[estilos.modulo, letra('cuerpo', 'semifuerte')]}>{modulo}</Text>
      <Titulo alineacion="inicio">{titulo}</Titulo>
    </View>
  );
}

const estilos = StyleSheet.create({
  cabeza: {
    gap: espaciado[1],
  },
  marca: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: espaciado[2],
    paddingBottom: espaciado[2],
  },
  logotipo: {
    width: espaciado[6],
    height: espaciado[6],
  },
  nombre: {
    color: color.semantico.accion,
    fontSize: tipografia.escala.titulo_menor,
  },
  modulo: {
    color: color.semantico.accion,
    fontSize: tipografia.escala.menor,
  },
});
