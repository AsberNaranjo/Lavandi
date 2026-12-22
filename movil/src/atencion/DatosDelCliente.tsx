// Lo mínimo para atender el pedido, en su tarjeta: el cliente con su teléfono y "Llamar", y cada dirección completa con
// "Abrir en el mapa" (pedidos-lavanderia-E04 y repartidor-E43). La lavandería lo ve desde que acepta el pedido; el
// repartidor, el contacto desde que acepta la oferta (sus direcciones ya las muestra su tarjeta, y aquí solo se les
// agrega el mapa). Las señas se escriben como en el resumen del pedido (senasEnTexto() y complementoEnTexto()).
//
// Son enlaces y no botones: el botón grande de la tarjeta es el del paso siguiente. Colores y medidas de theme.ts
// (ADR-0013); los íconos, de Icono.tsx.
import { StyleSheet, Text, View } from 'react-native';

import { complementoEnTexto, senasEnTexto } from '../direcciones/textos';
import { Enlace } from '../piezas/Enlace';
import { letra } from '../tema/letra';
import { color, espaciado, tipografia } from '../tema/theme';
import type { ClienteDelPedido, DireccionConPunto } from './api';
import { abrir, enlaceAlMapa, enlaceDeLlamada } from './enlaces';
import { TEXTOS_DE_LA_ATENCION as TEXTOS } from './textos';

/** El cliente: "Cliente", su nombre y su teléfono, con "Llamar" si lo tiene. */
export function ContactoDelCliente({ cliente }: { cliente: ClienteDelPedido }) {
  const { nombre, telefono } = cliente;
  return (
    <View style={estilos.dato} testID="dato-cliente">
      <Text style={[estilos.etiqueta, letra('cuerpo', 'regular')]}>{TEXTOS.cliente}</Text>
      <Text style={[estilos.valor, letra('cuerpo', 'semifuerte')]}>{nombre ?? TEXTOS.sinNombre}</Text>
      {telefono ? (
        <View style={estilos.enLinea}>
          <Text style={[estilos.linea, letra('cuerpo', 'regular')]}>{telefono}</Text>
          <Enlace texto={TEXTOS.llamar} icono="telefono" menor paraLeer={`${TEXTOS.llamar} a ${nombre ?? TEXTOS.sinNombre}`} alTocar={() => abrir(enlaceDeLlamada(telefono))} />
        </View>
      ) : null}
    </View>
  );
}

/** "Abrir en el mapa", con el punto de la dirección o, sin él, con sus señas. */
export function EnlaceAlMapa({ direccion, deQue }: { direccion: DireccionConPunto; deQue: string }) {
  return (
    <Enlace
      texto={TEXTOS.abrirEnElMapa}
      icono="mapa"
      menor
      paraLeer={`${TEXTOS.abrirEnElMapa}: ${deQue}`}
      alTocar={() => abrir(enlaceAlMapa(direccion.punto, `${senasEnTexto(direccion)}, ${direccion.municipio ?? ''}`))}
    />
  );
}

/** Una dirección completa: la etiqueta, las señas, el municipio y las referencias, y "Abrir en el mapa". */
export function DireccionParaAtender({
  etiqueta,
  direccion,
  testID,
}: {
  etiqueta: string;
  direccion: DireccionConPunto;
  testID: string;
}) {
  const complemento = complementoEnTexto(direccion);
  return (
    <View style={estilos.dato} testID={testID}>
      <Text style={[estilos.etiqueta, letra('cuerpo', 'regular')]}>{etiqueta}</Text>
      <Text style={[estilos.valor, letra('cuerpo', 'semifuerte')]}>{senasEnTexto(direccion)}</Text>
      {complemento ? <Text style={[estilos.linea, letra('cuerpo', 'regular')]}>{complemento}</Text> : null}
      <EnlaceAlMapa direccion={direccion} deQue={etiqueta} />
    </View>
  );
}

const estilos = StyleSheet.create({
  dato: {
    gap: espaciado[1],
  },
  enLinea: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    alignItems: 'center',
    columnGap: espaciado[3],
  },
  etiqueta: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.micro,
  },
  valor: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.menor,
    lineHeight: tipografia.escala.menor * tipografia.interlineado.normal,
  },
  linea: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.menor,
    lineHeight: tipografia.escala.menor * tipografia.interlineado.normal,
  },
});
