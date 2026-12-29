// El diálogo de confirmación de la app, con su letra, sus colores y sus botones, en lugar del de cada teléfono
// (estados-E35; C-322). La acción va arriba, con el botón principal, en rojo si quita algo; "Cancelar", abajo. Tocar
// fuera de la tarjeta o el "atrás" de Android es "Cancelar".
import { useSyncExternalStore } from 'react';
import { Modal, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';

import { letra } from '../tema/letra';
import { color, elevacion, espaciado, radio, tipografia } from '../tema/theme';
import { Boton } from './Boton';
import { Medallon } from './Icono';
import { escucharElDialogo, leerElDialogo, responderElDialogo } from './dialogoDeLaApp';

export function Dialogo() {
  const { abierto, titulo, texto, botones, icono } = useSyncExternalStore(escucharElDialogo, leerElDialogo);
  const cancelar = botones.find(({ style }) => style === 'cancel');
  const acciones = botones.filter((boton) => boton !== cancelar);

  const quitaAlgo = acciones.some(({ style }) => style === 'destructive');

  return (
    <Modal
      visible={abierto}
      transparent
      animationType="fade"
      statusBarTranslucent
      navigationBarTranslucent
      onRequestClose={() => responderElDialogo(cancelar)}
      testID="dialogo"
    >
      <View style={estilos.centro}>
        {/* El velo es un atajo para el dedo: quien usa lector de pantalla tiene "Cancelar". */}
        <Pressable
          testID="velo-del-dialogo"
          accessible={false}
          importantForAccessibility="no"
          onPress={() => responderElDialogo(cancelar)}
          style={estilos.velo}
        />
        <View accessibilityViewIsModal style={estilos.tarjeta}>
          <ScrollView style={estilos.lectura} contentContainerStyle={estilos.textos}>
            <Medallon
              nombre={icono ?? (quitaAlgo ? 'alerta' : 'pregunta')}
              lado={espaciado[8]}
              tono={quitaAlgo ? color.estado.error : undefined}
            />
            <Text accessibilityRole="header" style={[estilos.titulo, letra('titulares', 'fuerte')]}>
              {titulo}
            </Text>
            {texto ? <Text style={[estilos.texto, letra('cuerpo', 'regular')]}>{texto}</Text> : null}
          </ScrollView>
          <View style={estilos.botones}>
            {acciones.map((boton) => (
              <Boton
                key={boton.text}
                variante={boton.style === 'destructive' ? 'destructivo' : 'primario'}
                onPress={() => responderElDialogo(boton)}
              >
                {boton.text}
              </Boton>
            ))}
            {cancelar ? (
              <Boton variante="secundario" onPress={() => responderElDialogo(cancelar)}>
                {cancelar.text}
              </Boton>
            ) : null}
          </View>
        </View>
      </View>
    </Modal>
  );
}

// En tableta la tarjeta no se estira a todo lo ancho.
const ANCHO_MAXIMO = 420;

const estilos = StyleSheet.create({
  centro: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: espaciado[5],
    paddingVertical: espaciado[7],
  },
  velo: {
    ...StyleSheet.absoluteFill,
    backgroundColor: color.neutro[1000],
    opacity: 0.5,
  },
  tarjeta: {
    width: '100%',
    maxWidth: ANCHO_MAXIMO,
    maxHeight: '100%',
    gap: espaciado[5],
    padding: espaciado[5],
    borderRadius: radio.mayor,
    backgroundColor: color.semantico.superficie_elevada,
    boxShadow: elevacion[3],
  },
  // Con la letra del teléfono muy grande, el texto se desliza y los botones siguen a la vista.
  lectura: {
    flexGrow: 0,
    flexShrink: 1,
  },
  textos: {
    alignItems: 'center',
    gap: espaciado[2],
  },
  titulo: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.cuerpo_grande,
    textAlign: 'center',
  },
  texto: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.cuerpo,
    textAlign: 'center',
  },
  botones: {
    gap: espaciado[2],
  },
});
