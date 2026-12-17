// Lo que se ve en lugar de las lavanderías mientras no las hay: que se están buscando, para qué se usa la ubicación con
// "Continuar" para pedirla (cercanas-E03), que no hay permiso (cercanas-E05, bloqueado por DD-083) o que el teléfono no
// dio su ubicación, con "Intentar de nuevo" (UX-02). Con la respuesta del servidor, lista o falla, no muestra nada.
// Colores y medidas de theme.ts (ADR-0013).
import type { ReactNode } from 'react';
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';

import { Boton } from '../piezas/Boton';
import { INTENTAR_DE_NUEVO } from '../piezas/FallaConReintento';
import { letra } from '../tema/letra';
import { color, espaciado, tipografia } from '../tema/theme';
import { TEXTOS } from './textos';
import type { EstadoDeCercanas } from './useLavanderiasCercanas';

interface Propiedades {
  estado: EstadoDeCercanas;
  permitir: () => void;
  /** Vuelve a buscar, cuando el teléfono no dio su ubicación. */
  reintentar: () => void;
}

export function AvisoDeLaBusqueda({ estado, permitir, reintentar }: Propiedades) {
  switch (estado.fase) {
    case 'cargando':
    case 'consultando':
      return (
        <Aviso texto={TEXTOS.buscando}>
          <ActivityIndicator color={color.semantico.accion} />
        </Aviso>
      );
    case 'por-pedir':
      // Un solo botón, que abre el diálogo del sistema: ahí la persona decide si lo da.
      return (
        <Aviso texto={TEXTOS.permiso}>
          <Boton onPress={permitir}>Continuar</Boton>
        </Aviso>
      );
    case 'sin-permiso':
      return <Aviso texto={TEXTOS.sinPermiso} />;
    case 'sin-ubicacion':
      return (
        <Aviso texto={TEXTOS.sinUbicacion}>
          <Boton variante="secundario" onPress={reintentar}>
            {INTENTAR_DE_NUEVO}
          </Boton>
        </Aviso>
      );
    default:
      return null;
  }
}

function Aviso({ texto, children }: { texto: string; children?: ReactNode }) {
  return (
    <View style={estilos.aviso} testID="aviso-de-la-busqueda">
      <Text style={[estilos.texto, letra('cuerpo', 'regular')]}>{texto}</Text>
      {children}
    </View>
  );
}

const estilos = StyleSheet.create({
  aviso: {
    flex: 1,
    justifyContent: 'center',
    padding: espaciado[4],
    gap: espaciado[4],
  },
  texto: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.cuerpo,
    lineHeight: tipografia.escala.cuerpo * tipografia.interlineado.normal,
    textAlign: 'center',
  },
});
