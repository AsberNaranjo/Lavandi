// La barra inferior del Módulo A, como en la Propuesta 04 (a03-principal-mapa y a13-historial; cercanas-E28; C-329):
// Inicio, Pedidos, Ayuda y Perfil, cada una con su ícono. Va en esas cuatro pantallas. La elegida se distingue por el
// color y por la letra fuerte, y se anuncia como seleccionada. Desde Inicio, las demás se abren encima, para que "atrás"
// regrese a él; entre ellas, una toma el lugar de la otra.
import { useRouter, type Href } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { letra } from '../tema/letra';
import { accesibilidad, color, espaciado, grosor, tipografia } from '../tema/theme';
import { Icono, type NombreDeIcono } from './Icono';

type Entrada = 'inicio' | 'pedidos' | 'ayuda' | 'perfil';

const ENTRADAS: { clave: Entrada; texto: string; paraLeer: string; icono: NombreDeIcono; ruta: Href }[] = [
  { clave: 'inicio', texto: 'Inicio', paraLeer: 'Inicio', icono: 'inicio', ruta: '/inicio' },
  { clave: 'pedidos', texto: 'Pedidos', paraLeer: 'Mis pedidos', icono: 'pedido', ruta: '/pedidos' },
  { clave: 'ayuda', texto: 'Ayuda', paraLeer: 'Ayuda', icono: 'pregunta', ruta: '/ayuda' },
  { clave: 'perfil', texto: 'Perfil', paraLeer: 'Mi perfil', icono: 'persona', ruta: '/perfil' },
];

export function BarraInferior({ actual }: { actual: Entrada }) {
  const router = useRouter();

  function abrir(clave: Entrada, ruta: Href) {
    if (clave === actual) {
      return;
    }
    if (actual === 'inicio') {
      router.push(ruta);
    } else {
      // Si la pantalla ya está en la pila regresa a ella; si no, toma el lugar de la actual.
      router.dismissTo(ruta);
    }
  }

  return (
    <SafeAreaView edges={['bottom', 'left', 'right']} style={estilos.barra} testID="barra-inferior">
      <View style={estilos.fila}>
        {ENTRADAS.map(({ clave, texto, paraLeer, icono, ruta }) => {
          const esLaActual = clave === actual;
          const tono = esLaActual ? color.semantico.accion : color.semantico.texto_suave;
          return (
            <Pressable
              key={clave}
              role="link"
              accessibilityLabel={paraLeer}
              accessibilityState={{ selected: esLaActual }}
              onPress={() => abrir(clave, ruta)}
              style={({ pressed }) => [estilos.entrada, pressed ? estilos.presionada : null]}
            >
              <Icono nombre={icono} tamano={espaciado[5]} tono={tono} />
              <Text style={[estilos.texto, letra('cuerpo', esLaActual ? 'fuerte' : 'regular'), { color: tono }]}>{texto}</Text>
            </Pressable>
          );
        })}
      </View>
    </SafeAreaView>
  );
}

const estilos = StyleSheet.create({
  barra: {
    borderTopWidth: grosor.control,
    borderTopColor: color.semantico.borde,
    backgroundColor: color.semantico.superficie,
  },
  fila: {
    flexDirection: 'row',
  },
  entrada: {
    flex: 1,
    minHeight: accesibilidad.area_tactil_minima_dp,
    alignItems: 'center',
    justifyContent: 'center',
    gap: espaciado[1],
    paddingVertical: espaciado[2],
  },
  presionada: {
    backgroundColor: color.semantico.superficie_hundida,
  },
  texto: {
    fontSize: tipografia.escala.micro,
  },
});
