// Las estadísticas del repartidor, del Módulo C (openspec/changes/repartidor, repartidor-E28;
// NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #5). Se abren desde sus pedidos asignados. Piden al servidor, con
// la sesión, cuántas entregas completó hoy y esta semana, las suyas, contadas en la hora de su plaza y con la semana de
// lunes a domingo (design.md, lectura 5), y su ingreso total acumulado, la suma de los montos de todas sus entregas desde
// su alta (repartidor-E29), y las muestran tal cual. Debajo, cuántas entregas quedaron sin monto (E46), que el monto es
// informativo y, si es repartidor de una lavandería, que su pago lo acuerda con ella (E48). Con un servidor que todavía
// no manda el ingreso, no se muestra. Si no llegan, sin escenario propio, los mensajes generales de la app; si ya no
// opera (403), el módulo lo lleva a la espera.
//
// La composición sigue la imagen c05-estadisticas de la Propuesta 04, con la tarjeta de cifras de las estadísticas de la
// lavandería y su calificación promedio, como la da el servidor (C-200; M12 de la auditoría del 2026-12-07). Del mock no
// entra el desglose por día (proposal.md, "Fuera del contrato"). El ingreso es la implementación provisional de C-318
// (decisión 5 del acta del 2026-12-19); DD-019 sigue abierta.
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';

import { pesosDelServidor, promedioEnTexto } from '../../src/historial-lavanderia/textos';
import { useRegresar } from '../../src/navegacion/regresar';
import { FallaConReintento } from '../../src/piezas/FallaConReintento';
import { Pantalla } from '../../src/piezas/Pantalla';
import { Parrafo } from '../../src/piezas/Parrafo';
import { TarjetaDeCifras, type Cifra } from '../../src/piezas/TarjetaDeCifras';
import {
  consultarEstadisticasDelRepartidor,
  type EstadisticasDelRepartidor as Estadisticas,
} from '../../src/repartidor/api';
import { ElMontoInforma } from '../../src/repartidor/ElMontoInforma';
import { RUTA_DE_LOS_PEDIDOS_DEL_REPARTIDOR } from '../../src/repartidor/rutas';
import {
  entregasSinMontoEnTexto,
  mensajeDelRepartidor,
  TEXTOS_DEL_REPARTIDOR as TEXTOS,
} from '../../src/repartidor/textos';
import { useLecturaDelRepartidor } from '../../src/repartidor/useLecturaDelRepartidor';
import { letra } from '../../src/tema/letra';
import { color, espaciado, tipografia } from '../../src/tema/theme';

export default function EstadisticasDelRepartidor() {
  const regresar = useRegresar(RUTA_DE_LOS_PEDIDOS_DEL_REPARTIDOR);
  const estado = useLecturaDelRepartidor(consultarEstadisticasDelRepartidor);
  const sinMonto = estado.fase === 'lista' ? entregasSinMontoEnTexto(estado.datos.entregas_sin_monto) : null;

  return (
    <Pantalla desplazable encabezado={{ titulo: TEXTOS.misEstadisticas, alRegresar: regresar }}>
      {estado.fase === 'cargando' ? (
        <View style={estilos.cargando}>
          <ActivityIndicator color={color.semantico.accion} />
          <Text style={[estilos.suave, letra('cuerpo', 'regular')]}>{TEXTOS.cargandoLasEstadisticas}</Text>
        </View>
      ) : null}
      {estado.fase === 'lista' ? (
        <>
          <TarjetaDeCifras cifras={cifrasDe(estado.datos)} />
          <Parrafo alineacion="inicio">{TEXTOS.laSemana}</Parrafo>
          {sinMonto ? <Parrafo alineacion="inicio">{sinMonto}</Parrafo> : null}
          <ElMontoInforma deUnaLavanderia={estado.datos.de_una_lavanderia} />
        </>
      ) : null}
      <FallaConReintento
        texto={estado.fase === 'error' ? mensajeDelRepartidor(estado.falla) : undefined}
        alReintentar={estado.reintentar}
      />
    </Pantalla>
  );
}

// Las cifras de la tarjeta: las entregas, la calificación y, si el servidor lo manda, el ingreso total acumulado (E29).
function cifrasDe(datos: Estadisticas): Cifra[] {
  const cifras: Cifra[] = [
    { testID: 'entregas-del-dia', etiqueta: TEXTOS.entregasDeHoy, valor: datos.entregas_del_dia },
    { testID: 'entregas-de-la-semana', etiqueta: TEXTOS.entregasDeLaSemana, valor: datos.entregas_de_la_semana },
    {
      testID: 'calificacion-promedio',
      etiqueta: TEXTOS.calificacionPromedio,
      valor: promedioEnTexto(datos.calificacion_promedio),
    },
  ];
  if (datos.ingreso_acumulado !== null) {
    cifras.push({
      testID: 'ingreso-acumulado',
      etiqueta: TEXTOS.ingresoAcumulado,
      valor: pesosDelServidor(datos.ingreso_acumulado),
    });
  }
  return cifras;
}

const estilos = StyleSheet.create({
  cargando: {
    alignItems: 'center',
    gap: espaciado[3],
    paddingVertical: espaciado[5],
  },
  suave: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.cuerpo,
  },
});
