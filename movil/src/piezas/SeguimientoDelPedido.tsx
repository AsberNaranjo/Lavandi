// El seguimiento del estado del pedido, componente 3 del design system (vault/design-system/componentes.md;
// NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #12). Los cinco estados son literales del contrato y llegan del
// servidor: no se renombran, no se agrupan y no se agrega un sexto. Arriba, el folio y la lavandería del pedido, y el
// estado actual en su insignia, con su nombre escrito y el color propio de color.pedido. Debajo, los cinco en orden:
//
// - cumplido: la marca llena con la palomita y la hora en que el pedido llegó a él (estados-E24);
// - actual: la marca con el color del estado, el nombre en fuerte y su hora;
// - pendiente: la marca vacía, el nombre en texto suave y "Pendiente", sin hora.
//
// La hora lleva su día cuando no es de hoy en la plaza ("Ayer, 01:45"). El pedido cancelado es la única excepción a los
// cinco: muestra los que ocurrieron y, como actual, "Cancelado" (src/estados/seguimiento.ts; estados-E20).
//
// El color nunca va solo: cada estado lleva su nombre y su situación en texto, y el lector de pantalla los lee juntos
// (design system, reglas transversales). La composición es la de la imagen a12-seguimiento de la Propuesta 04 y la
// muestra del design system. De la imagen "Ve en qué va su pedido" de la presentación para lavanderías socias entran,
// por C-309, la barra con un tramo por estado, la frase del estado actual (estados-E33) y hace cuánto se consultó
// (estados-E34); la barra repite la lista, así que el lector de pantalla no la lee. No entra el detalle de la
// recolección, la dirección y el peso (resumen-y-confirmacion, DD-012). "Cancelar pedido" va fuera de la tarjeta, en la pantalla (src/estados/CancelacionDelPedido.tsx; C-259 y
// C-289). Colores y medidas de theme.ts (ADR-0013).
//
// La palomita es el carácter "✓" con la escala tipográfica, como en el selector de fecha y hora: la app no tiene una
// librería de íconos. Su trazo depende de la letra del sistema y se revisa en un teléfono real.
import { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';

import type { PasoALaVista, Situacion } from '../estados/seguimiento';
import {
  actualizadoHace,
  fraseDelEstado,
  pasoParaLeer,
  pedidoConFolio,
  TEXTOS_DEL_SEGUIMIENTO,
} from '../estados/textos';
import { letra } from '../tema/letra';
import { color, espaciado, grosor, radio, tipografia } from '../tema/theme';
import { colorDelEstado, InsigniaDeEstado } from './InsigniaDeEstado';

interface Propiedades {
  /** Vacío hasta Confirmado: sin él no hay "Pedido …". */
  folio: string | null;
  /** El nombre de la lavandería del pedido. */
  lavanderia: string;
  /** Los cinco, en orden, con su situación y su hora. */
  pasos: readonly PasoALaVista[];
  /** Cuándo llegó la última consulta, en milisegundos del reloj; sin ella no se dice (estados-E34). */
  actualizadoEn?: number | null;
}

export function SeguimientoDelPedido({ folio, lavanderia, pasos, actualizadoEn = null }: Propiedades) {
  const actual = pasos.find((paso) => paso.situacion === 'actual');
  const frase = actual ? fraseDelEstado(actual.codigo) : null;
  return (
    <View style={estilos.tarjeta} testID="seguimiento">
      <View style={estilos.cabecera}>
        <View style={estilos.identidad}>
          {folio ? <Text style={[estilos.folio, letra('titulares', 'fuerte')]}>{pedidoConFolio(folio)}</Text> : null}
          <Text style={[estilos.lavanderia, letra('cuerpo', 'regular')]}>{lavanderia}</Text>
        </View>
        {/* El estado actual, con el punto y el nombre en el color del estado. */}
        {actual ? <InsigniaDeEstado codigo={actual.codigo} nombre={actual.nombre} testID="estado-actual" /> : null}
      </View>
      <Barra pasos={pasos} />
      {frase ? (
        <Text testID="frase-del-estado" style={[estilos.frase, letra('cuerpo', 'regular')]}>
          {frase}
        </Text>
      ) : null}
      {actualizadoEn !== null ? <ActualizadoHace desde={actualizadoEn} /> : null}
      <Text accessibilityRole="header" style={[estilos.tituloDelDetalle, letra('cuerpo', 'fuerte')]}>
        {TEXTOS_DEL_SEGUIMIENTO.detalle}
      </Text>
      <View>
        {pasos.map((paso, indice) => (
          <Paso key={paso.codigo} paso={paso} ultimo={indice === pasos.length - 1} />
        ))}
      </View>
    </View>
  );
}

function Paso({ paso, ultimo }: { paso: PasoALaVista; ultimo: boolean }) {
  const { codigo, nombre, situacion, hora } = paso;
  const detalle = situacion === 'pendiente' ? TEXTOS_DEL_SEGUIMIENTO.pendiente : hora;
  return (
    <View testID={`paso-${codigo}`} accessible accessibilityLabel={pasoParaLeer(paso)} style={estilos.paso}>
      <View style={estilos.riel}>
        <Marca codigo={codigo} situacion={situacion} />
        {ultimo ? null : <View style={[estilos.linea, situacion === 'cumplido' ? estilos.lineaCumplida : null]} />}
      </View>
      <View style={[estilos.textoDelPaso, ultimo ? null : estilos.separacion]}>
        <Text style={[estilos.nombre, estiloDelNombre(situacion)]}>{nombre}</Text>
        {detalle ? <Text style={[estilos.detalle, letra('cuerpo', 'regular')]}>{detalle}</Text> : null}
      </View>
    </View>
  );
}

// La barra de arriba: un tramo por estado, verde si está cumplido, con el color del estado si es el actual y gris si
// está pendiente, con su nombre debajo y la palomita en los cumplidos (estados-E33). Repite la lista, así que el lector
// de pantalla no la lee.
function Barra({ pasos }: { pasos: readonly PasoALaVista[] }) {
  return (
    <View
      testID="barra"
      style={estilos.barra}
      accessibilityElementsHidden
      importantForAccessibility="no-hide-descendants"
    >
      {pasos.map(({ codigo, nombre, situacion }) => (
        <View key={codigo} style={estilos.columnaDeLaBarra}>
          <View testID={`tramo-${codigo}`} style={[estilos.tramo, { backgroundColor: colorDelTramo(codigo, situacion) }]} />
          <Text style={[estilos.palomitaDeLaBarra, letra('cuerpo', 'fuerte')]}>{situacion === 'cumplido' ? '✓' : ' '}</Text>
          <Text
            numberOfLines={2}
            style={[estilos.nombreDelTramo, situacion === 'actual' ? letra('cuerpo', 'fuerte') : letra('cuerpo', 'regular')]}
          >
            {nombre}
          </Text>
        </View>
      ))}
    </View>
  );
}

function colorDelTramo(codigo: string, situacion: Situacion): string {
  switch (situacion) {
    case 'cumplido':
      return color.estado.exito;
    case 'actual':
      return colorDelEstado(codigo);
    case 'pendiente':
      return color.semantico.borde;
  }
}

const UN_SEGUNDO_MS = 1_000;

// "Actualizado hace 10 s · se consulta cada 30 s", contando cada segundo desde la última consulta que llegó
// (estados-E34). Cuenta solo mientras se ve: al dejar la pantalla se quita su reloj.
function ActualizadoHace({ desde }: { desde: number }) {
  const [ahora, setAhora] = useState(() => Date.now());
  // El reloj vuelve a empezar con cada consulta que llega, para que los segundos caigan parejos desde ella.
  useEffect(() => {
    const reloj = setInterval(() => setAhora(Date.now()), UN_SEGUNDO_MS);
    return () => clearInterval(reloj);
  }, [desde]);
  // Recién llegada una consulta, `ahora` todavía es de antes: cuenta como 0.
  const segundos = Math.floor((Math.max(ahora, desde) - desde) / UN_SEGUNDO_MS);
  return (
    <Text testID="actualizado" style={[estilos.actualizado, letra('cuerpo', 'regular')]}>
      {actualizadoHace(segundos)}
    </Text>
  );
}

// La marca de cada estado en el riel: llena con la palomita, con el color del estado o vacía.
function Marca({ codigo, situacion }: Pick<PasoALaVista, 'codigo' | 'situacion'>) {
  if (situacion === 'cumplido') {
    return (
      <View style={[estilos.marca, estilos.marcaCumplida]}>
        <Text
          style={[estilos.palomita, letra('cuerpo', 'fuerte')]}
          accessibilityElementsHidden
          importantForAccessibility="no-hide-descendants"
        >
          ✓
        </Text>
      </View>
    );
  }
  if (situacion === 'actual') {
    const tono = colorDelEstado(codigo);
    return (
      <View style={[estilos.marca, { borderColor: tono }]}>
        <View style={[estilos.punto, { backgroundColor: tono }]} />
      </View>
    );
  }
  return <View style={estilos.marca} />;
}

// El nombre de cada estado: el actual en fuerte, los cumplidos en semifuerte y los pendientes en texto suave. La letra se
// pide al dibujarse, cuando ya cargó (src/tema/letra.ts).
function estiloDelNombre(situacion: Situacion) {
  switch (situacion) {
    case 'cumplido':
      return [estilos.nombreCumplido, letra('cuerpo', 'semifuerte')];
    case 'actual':
      return [estilos.nombreActual, letra('cuerpo', 'fuerte')];
    case 'pendiente':
      return [estilos.nombrePendiente, letra('cuerpo', 'regular')];
  }
}

const estilos = StyleSheet.create({
  tarjeta: {
    gap: espaciado[4],
    padding: espaciado[4],
    borderWidth: grosor.control,
    borderColor: color.semantico.borde,
    borderRadius: radio.grande,
    backgroundColor: color.semantico.superficie,
  },
  cabecera: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    justifyContent: 'space-between',
    gap: espaciado[3],
  },
  identidad: {
    flex: 1,
    gap: espaciado[1],
  },
  folio: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.cuerpo_grande,
  },
  lavanderia: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.cuerpo,
  },
  punto: {
    width: espaciado[2],
    height: espaciado[2],
    borderRadius: radio.pildora,
  },
  paso: {
    flexDirection: 'row',
    gap: espaciado[3],
  },
  riel: {
    width: espaciado[5],
    alignItems: 'center',
  },
  marca: {
    width: espaciado[5],
    height: espaciado[5],
    alignItems: 'center',
    justifyContent: 'center',
    borderWidth: grosor.foco,
    borderColor: color.semantico.borde_fuerte,
    borderRadius: radio.pildora,
    backgroundColor: color.semantico.superficie,
  },
  marcaCumplida: {
    borderColor: color.estado.exito,
    backgroundColor: color.estado.exito,
  },
  palomita: {
    color: color.semantico.texto_inverso,
    fontSize: tipografia.escala.micro,
    lineHeight: tipografia.escala.micro * tipografia.interlineado.apretado,
  },
  linea: {
    flexGrow: 1,
    width: grosor.foco,
    minHeight: espaciado[4],
    marginVertical: espaciado[1],
    borderRadius: radio.pildora,
    backgroundColor: color.semantico.borde,
  },
  lineaCumplida: {
    backgroundColor: color.estado.exito,
  },
  textoDelPaso: {
    flex: 1,
    gap: espaciado[1],
  },
  separacion: {
    paddingBottom: espaciado[4],
  },
  nombre: {
    fontSize: tipografia.escala.cuerpo_grande,
    lineHeight: tipografia.escala.cuerpo_grande * tipografia.interlineado.apretado,
  },
  nombreCumplido: {
    color: color.semantico.texto,
  },
  nombreActual: {
    color: color.semantico.texto,
  },
  nombrePendiente: {
    color: color.semantico.texto_suave,
  },
  detalle: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.menor,
    fontVariant: ['tabular-nums'],
  },
  barra: {
    flexDirection: 'row',
    gap: espaciado[1],
  },
  columnaDeLaBarra: {
    flex: 1,
    alignItems: 'center',
  },
  tramo: {
    alignSelf: 'stretch',
    height: espaciado[1],
    borderRadius: radio.pildora,
  },
  palomitaDeLaBarra: {
    color: color.estado.exito,
    fontSize: tipografia.escala.micro,
    lineHeight: tipografia.escala.micro * tipografia.interlineado.apretado,
    marginTop: espaciado[1],
  },
  nombreDelTramo: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.micro,
    lineHeight: tipografia.escala.micro * tipografia.interlineado.apretado,
    textAlign: 'center',
  },
  frase: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.cuerpo,
  },
  actualizado: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.menor,
    fontVariant: ['tabular-nums'],
  },
  tituloDelDetalle: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.cuerpo_grande,
  },
});
