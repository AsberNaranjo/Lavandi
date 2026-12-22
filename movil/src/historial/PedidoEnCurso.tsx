// El pedido en curso arriba de la pantalla principal (cercanas-E28; C-329): su folio, su lavandería y en qué va. Se toca
// completo y abre su seguimiento. Colores y medidas de theme.ts (ADR-0013).
import { Pressable, StyleSheet, Text, View } from 'react-native';

import { pedidoConFolio } from '../estados/textos';
import { InsigniaDeEstado } from '../piezas/InsigniaDeEstado';
import { letra } from '../tema/letra';
import { color, elevacion, espaciado, grosor, radio, tipografia } from '../tema/theme';
import type { PedidoDelHistorial } from './api';
import { AvanceDelPedido } from './AvanceDelPedido';
import { pedidoParaLeer } from './textos';

export function PedidoEnCurso({ pedido, alTocar }: { pedido: PedidoDelHistorial; alTocar: () => void }) {
  const { id_publico: idPublico, folio, lavanderia, estado } = pedido;
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={pedidoParaLeer(pedido)}
      onPress={alTocar}
      testID={`en-curso-${idPublico}`}
      style={({ pressed }) => [estilos.tarjeta, pressed ? estilos.presionada : null]}
    >
      <View style={estilos.cabecera}>
        <View style={estilos.crece}>
          {folio ? <Text style={[estilos.folio, letra('titulares', 'fuerte')]}>{pedidoConFolio(folio)}</Text> : null}
          <Text style={[estilos.lavanderia, letra('cuerpo', 'regular')]}>{lavanderia.nombre}</Text>
        </View>
        <InsigniaDeEstado codigo={estado.codigo} nombre={estado.nombre} testID="estado-del-pedido" />
      </View>
      <AvanceDelPedido pedido={pedido} conFrase={false} />
    </Pressable>
  );
}

const estilos = StyleSheet.create({
  tarjeta: {
    padding: espaciado[4],
    borderWidth: grosor.control,
    borderColor: color.semantico.borde,
    borderRadius: radio.grande,
    backgroundColor: color.semantico.superficie,
    boxShadow: elevacion[1],
  },
  presionada: {
    backgroundColor: color.semantico.superficie_hundida,
  },
  cabecera: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: espaciado[3],
  },
  crece: {
    flex: 1,
  },
  folio: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.cuerpo_grande,
  },
  lavanderia: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.menor,
  },
});
