// La pantalla de la asignación de un pedido a un repartidor, la misma en la administración y en la lavandería
// (NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #2, "Pedidos asignados", sin asignación automática; C-260;
// repartidor-E38 a E42). Arriba, el pedido: su folio, su estado y quién lo reparte ("Sin repartidor", "Ana · por
// aceptar", "Ana · aceptado" o "Ana · lo rechazó: <motivo>"). Debajo, "Repartidores": cada uno con su nombre, su vehículo
// y su lavandería, y "Asignar", que pide confirmación con el folio y el nombre (useAsignacion). El que ya lo tiene, por
// aceptar o aceptado, dice "Asignado" y no se toca.
//
// Qué repartidores salen lo decide el servidor: a la administración, los activos de la plaza del pedido; a la
// lavandería, solo los suyos. Sin ninguno, la pantalla lo dice con el texto de cada módulo. Un pedido que ya no se
// asigna (entregado, rechazado por la lavandería o cancelado) lo dice y no ofrece ningún botón.
//
// Mientras no llega la respuesta, "Cargando los repartidores…"; si no llega, los mensajes generales de la app e "Intentar
// de nuevo". Colores y medidas de theme.ts (ADR-0013); sin librería ni íconos. La lavandería la pide en la columna de
// lectura, que en una tableta va centrada y de 640 dp como máximo (pedidos-lavanderia-E20; C-314 y C-318); la
// administración la deja como estaba.
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';

import { pedidoConFolio } from '../estados/textos';
import { Boton } from '../piezas/Boton';
import { InsigniaDeEstado } from '../piezas/InsigniaDeEstado';
import { MensajeDeError } from '../piezas/MensajeDeError';
import { Pantalla } from '../piezas/Pantalla';
import { Parrafo } from '../piezas/Parrafo';
import { colorDelEstadoOperativo } from '../piezas/TarjetaDePedidoDeLavanderia';
import { TituloDeSeccion } from '../piezas/TituloDeSeccion';
import { letra } from '../tema/letra';
import { color, espaciado, grosor, radio, tipografia } from '../tema/theme';
import { tieneRepartidor, type PedidoQueSeAsigna, type RepartidorQueSeAsigna } from './api';
import { detalleDelRepartidor, repartidorEnTexto, TEXTOS_DE_LA_ASIGNACION as TEXTOS } from './textos';
import { mensajeDeLaAsignacion, useAsignacion, type FuentesDeLaAsignacion } from './useAsignacion';

interface Propiedades<P extends PedidoQueSeAsigna> {
  /** Cómo pide el módulo el pedido con sus repartidores y cómo manda la asignación; memorizadas. */
  fuentes: FuentesDeLaAsignacion<P> | null;
  /** Lo que hace la pantalla al asignar: regresar a la lista de pedidos. */
  alAsignar: (pedido: P) => void;
  alRegresar: () => void;
  /** Lo que dice la pantalla si no hay a quién asignar, con el texto de cada módulo. */
  sinRepartidores: string;
  /** En una tableta, el contenido en la columna de lectura (src/piezas/Pantalla.tsx). */
  columnaDeLectura?: boolean;
}

export function PantallaDeAsignacion<P extends PedidoQueSeAsigna>({
  fuentes,
  alAsignar,
  alRegresar,
  sinRepartidores,
  columnaDeLectura = false,
}: Propiedades<P>) {
  const { asignacion, falla, enviando, aviso, consultarDeNuevo, elegir } = useAsignacion(fuentes, alAsignar);
  const pedido = asignacion?.pedido ?? null;

  return (
    <Pantalla desplazable columnaDeLectura={columnaDeLectura} encabezado={{ titulo: TEXTOS.titulo, alRegresar }}>
      {pedido ? <ElPedido pedido={pedido} /> : null}
      {asignacion === null && falla === null ? (
        <View style={estilos.cargando}>
          <ActivityIndicator color={color.semantico.accion} />
          <Text style={[estilos.suave, letra('cuerpo', 'regular')]}>{TEXTOS.cargando}</Text>
        </View>
      ) : null}
      {falla ? (
        <>
          <MensajeDeError texto={mensajeDeLaAsignacion(falla)} />
          <Boton variante="secundario" onPress={consultarDeNuevo}>
            {TEXTOS.intentarDeNuevo}
          </Boton>
        </>
      ) : null}
      <MensajeDeError texto={aviso ?? undefined} />
      {asignacion && pedido && !pedido.asignable ? <Parrafo alineacion="inicio">{TEXTOS.noSeAsigna}</Parrafo> : null}
      {asignacion && pedido?.asignable ? (
        <>
          <TituloDeSeccion>{TEXTOS.repartidores}</TituloDeSeccion>
          {asignacion.repartidores.length === 0 ? <Parrafo alineacion="inicio">{sinRepartidores}</Parrafo> : null}
          {asignacion.repartidores.map((repartidor) => (
            <FilaDelRepartidor
              key={repartidor.id_publico}
              repartidor={repartidor}
              loTiene={tieneRepartidor(pedido) && pedido.repartidor?.id_publico === repartidor.id_publico}
              enviando={enviando === repartidor.id_publico}
              bloqueado={enviando !== null}
              alElegir={() => elegir(repartidor)}
            />
          ))}
        </>
      ) : null}
    </Pantalla>
  );
}

// El pedido que se asigna: "Pedido <folio>", la insignia de su estado y quién lo reparte.
function ElPedido({ pedido }: { pedido: PedidoQueSeAsigna }) {
  return (
    <View style={estilos.tarjeta} testID={`pedido-${pedido.id_publico}`}>
      <View style={estilos.cabecera}>
        <Text style={[estilos.folio, letra('cuerpo', 'semifuerte')]}>{pedidoConFolio(pedido.folio)}</Text>
        <InsigniaDeEstado
          codigo={pedido.estado.codigo}
          nombre={pedido.estado.nombre}
          forma="cuadrada"
          tono={colorDelEstadoOperativo(pedido.estado.codigo)}
          testID="estado-del-pedido"
        />
      </View>
      <Text style={[estilos.suave, letra('cuerpo', 'regular')]} testID="repartidor-del-pedido">
        {repartidorEnTexto(pedido.repartidor)}
      </Text>
    </View>
  );
}

interface PropiedadesDeLaFila {
  repartidor: RepartidorQueSeAsigna;
  /** Ya lo tiene, por aceptar o aceptado: dice "Asignado" y no se toca. */
  loTiene: boolean;
  enviando: boolean;
  /** Mientras se manda otra asignación, ninguna fila se toca. */
  bloqueado: boolean;
  alElegir: () => void;
}

function FilaDelRepartidor({ repartidor, loTiene, enviando, bloqueado, alElegir }: PropiedadesDeLaFila) {
  const nombre = repartidor.nombre ?? TEXTOS.sinNombre;
  return (
    <View style={estilos.tarjeta} testID={`repartidor-${repartidor.id_publico}`}>
      <Text style={[estilos.nombre, letra('cuerpo', 'semifuerte')]}>{nombre}</Text>
      <Text style={[estilos.suave, letra('cuerpo', 'regular')]}>{detalleDelRepartidor(repartidor)}</Text>
      <Boton
        variante="secundario"
        ocupado={enviando}
        deshabilitado={loTiene || bloqueado}
        paraLeer={loTiene ? `${TEXTOS.asignado}: ${nombre}` : `${TEXTOS.asignar} a ${nombre}`}
        onPress={alElegir}
      >
        {loTiene ? TEXTOS.asignado : TEXTOS.asignar}
      </Boton>
    </View>
  );
}

const estilos = StyleSheet.create({
  cargando: {
    alignItems: 'center',
    gap: espaciado[3],
    paddingVertical: espaciado[5],
  },
  tarjeta: {
    gap: espaciado[2],
    padding: espaciado[4],
    borderWidth: grosor.control,
    borderColor: color.semantico.borde,
    borderRadius: radio.grande,
    backgroundColor: color.semantico.superficie,
  },
  cabecera: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: espaciado[3],
  },
  folio: {
    flexShrink: 1,
    color: color.semantico.texto,
    fontSize: tipografia.escala.menor,
  },
  nombre: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.cuerpo,
  },
  suave: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.menor,
    lineHeight: tipografia.escala.menor * tipografia.interlineado.normal,
  },
});
