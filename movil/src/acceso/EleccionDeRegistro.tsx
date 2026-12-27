// La elección del registro, "¿Quieres pedir o repartir?" (C-256; registro-E35 y repartidor-E04), arriba de los dos
// registros de la entrada: el del usuario (app/registro.tsx, Módulo A) y el del repartidor
// (app/registro-de-repartidor.tsx, Módulo C). Cada pestaña es uno de los dos registros, y la elegida es la de la pantalla
// abierta. Elegir la otra cambia de registro sin apilarlo: la pantalla se reemplaza, así "Regresar", el regreso de
// Android y el gesto de iPhone vuelven a la pantalla que abrió el registro, como hasta ahora (C-236).
//
// Debajo, la nota para quien tiene una lavandería: su cuenta la da la administración (C-256; alta-lavanderias-E32).
// Los textos viven en ./textos.ts. Se arma con las piezas de la app (Pestanas) y los tokens (ADR-0013).
import { useRouter, type Href } from 'expo-router';
import { StyleSheet, Text, View } from 'react-native';

import { Pestanas } from '../piezas/Pestanas';
import { RUTA_DEL_REGISTRO_DEL_REPARTIDOR } from '../repartidor/rutas';
import { letra } from '../tema/letra';
import { color, espaciado, tipografia } from '../tema/theme';
import { TEXTOS_DE_LA_ENTRADA as TEXTOS } from './textos';

export type Eleccion = 'pedir' | 'repartir';

/** El registro del usuario, sin sesión: la pantalla a la que lleva "Regístrate" del inicio de sesión. */
export const RUTA_DEL_REGISTRO: Href = '/registro';

/** El registro de cada elección. */
const REGISTROS: Readonly<Record<Eleccion, Href>> = {
  pedir: RUTA_DEL_REGISTRO,
  repartir: RUTA_DEL_REGISTRO_DEL_REPARTIDOR,
};

const PESTANAS: readonly { clave: Eleccion; texto: string }[] = [
  { clave: 'pedir', texto: TEXTOS.pedir },
  { clave: 'repartir', texto: TEXTOS.repartir },
];

export function EleccionDeRegistro({ elegida }: { elegida: Eleccion }) {
  const router = useRouter();

  function elegir(eleccion: Eleccion) {
    if (eleccion !== elegida) {
      router.replace(REGISTROS[eleccion]);
    }
  }

  return (
    <View style={estilos.eleccion} testID="eleccion-de-registro">
      <Text style={[estilos.pregunta, letra('cuerpo', 'semifuerte')]}>
        {TEXTOS.quieresPedirORepartir}
      </Text>
      <Pestanas pestanas={PESTANAS} elegida={elegida} alElegir={elegir} />
      <Text style={[estilos.nota, letra('cuerpo', 'regular')]}>{TEXTOS.tienesUnaLavanderia}</Text>
    </View>
  );
}

const estilos = StyleSheet.create({
  eleccion: {
    gap: espaciado[2],
  },
  pregunta: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.cuerpo,
  },
  nota: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.menor,
    lineHeight: tipografia.escala.menor * tipografia.interlineado.normal,
  },
});
