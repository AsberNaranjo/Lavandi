// Quién reparte el pedido, en la fila del monitoreo de la administración y en la tarjeta de los pedidos de la lavandería
// (repartidor-E42): "Repartidor: Sin repartidor", "Repartidor: Ana · por aceptar", "Repartidor: Ana · aceptado" o
// "Repartidor: Ana · lo rechazó: <motivo>". Si el pedido se puede asignar, al lado va el enlace "Asignar repartidor", o
// "Reasignar" si ya hay alguien que lo lleva o que no responde, que abre la pantalla de la asignación de su módulo
// (repartidor-E38 a E41). Tras un rechazo, el pedido queda otra vez para asignar (repartidor-E18).
//
// Es un enlace y no un botón: el botón grande de la tarjeta es el del paso siguiente del pedido. Colores y medidas de
// theme.ts (ADR-0013).
import { StyleSheet, Text, View } from 'react-native';

import { Enlace } from '../piezas/Enlace';
import { Icono } from '../piezas/Icono';
import { letra } from '../tema/letra';
import { color, espaciado, tipografia } from '../tema/theme';
import type { PedidoQueSeAsigna } from './api';
import { botonDeLaAsignacion, repartidorEnTexto } from './textos';

interface Propiedades {
  pedido: Pick<PedidoQueSeAsigna, 'id_publico' | 'folio' | 'repartidor' | 'asignable'>;
  /** Abre la asignación; sin ella, o si el pedido ya no se asigna, no hay enlace. */
  alAsignar?: () => void;
}

/** "Repartidor: Ana · por aceptar". */
export function repartidorDelPedido(pedido: Pick<PedidoQueSeAsigna, 'repartidor'>): string {
  return `Repartidor: ${repartidorEnTexto(pedido.repartidor)}`;
}

export function QuienLoReparte({ pedido, alAsignar }: Propiedades) {
  const boton = botonDeLaAsignacion(pedido);
  return (
    <View style={estilos.linea} testID={`asignacion-${pedido.id_publico}`}>
      <View style={estilos.quien}>
        <Icono nombre="reparto" tono={color.semantico.texto_suave} />
        <Text style={[estilos.texto, letra('cuerpo', 'regular')]}>{repartidorDelPedido(pedido)}</Text>
      </View>
      {pedido.asignable && alAsignar ? (
        <Enlace texto={boton} icono="agregarPersona" alTocar={alAsignar} menor paraLeer={`${boton} al pedido ${pedido.folio}`} />
      ) : null}
    </View>
  );
}

const estilos = StyleSheet.create({
  linea: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    alignItems: 'center',
    justifyContent: 'space-between',
    columnGap: espaciado[3],
    rowGap: espaciado[1],
  },
  quien: {
    flexShrink: 1,
    flexDirection: 'row',
    alignItems: 'center',
    gap: espaciado[2],
  },
  texto: {
    flexShrink: 1,
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.menor,
    lineHeight: tipografia.escala.menor * tipografia.interlineado.normal,
  },
});
