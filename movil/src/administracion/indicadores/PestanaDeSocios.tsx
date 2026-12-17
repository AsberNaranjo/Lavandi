// La pestaña Socios de los indicadores (administracion-app-E48 y E53; imágenes 46 y 47 de la Propuesta 06), con las
// cifras de GET /api/administracion/indicadores/socios:
//
// - F-I06, las lavanderías activas frente a registradas, como indicador destacado ("3 de 5"), con las registradas que no
//   operan debajo y su descarga (indicadores-E11; administracion-app-E54). Es la foto de hoy. Qué es activa y qué es
//   registrada es la lectura provisional de DD-083: la tarjeta la marca por confirmar;
// - F-I07, la calificación promedio de cada lavandería en un ranking con semáforo, con la regla de indicadores-E12 y E13
//   ("Ranking con semáforo"; NSV-2026-001-v8.pdf:22:ANEXO A, Sección A.5): el lugar, la calificación y el color con su
//   texto que da el servidor; la que no tiene calificaciones, sin lugar ni semáforo. Debajo, los cortes que se usan;
//   mientras EL CLIENTE no da los suyos son provisionales, y la tarjeta los marca por confirmar (DD-114,
//   indicadores-E14);
// - F-I08, las entregas completadas por repartidor en una tabla, con su plaza, con la regla de indicadores-E15 ("Tabla
//   comparativa"), en el orden del servidor, de más a menos entregas.
//
// Ninguna cifra sale de aquí: todas las da el servidor. Los tres llevan su "Descargar", con el rango de la pantalla
// (administracion-app-E56; imágenes 46 y 47).
import { StyleSheet, Text } from 'react-native';

import { IndicadorDestacado } from '../../piezas/IndicadorDestacado';
import { RankingConSemaforo } from '../../piezas/RankingConSemaforo';
import { TablaComparativa } from '../../piezas/TablaComparativa';
import { letra } from '../../tema/letra';
import { color, tipografia } from '../../tema/theme';
import type { RangoAjustado } from '../rango/rango';
import type { IndicadoresDeSocios } from './api';
import { NotaDelIndicador, RenglonQueEspera, TarjetaDelIndicador } from './TarjetaDelIndicador';
import {
  activasDeRegistradas,
  calificacionEnTexto,
  cortesEnTexto,
  DD_DE_LOS_INDICADORES,
  lasQueNoOperan,
  TEXTOS_DE_LOS_INDICADORES as TEXTOS,
} from './textos';

interface Propiedades {
  indicadores: IndicadoresDeSocios;
  /** El rango que usó el servidor: el de la descarga por omisión. */
  rango: RangoAjustado;
}

export function PestanaDeSocios({ indicadores, rango }: Propiedades) {
  const { lavanderias, cortes } = indicadores.calificacion_por_lavanderia;
  const { repartidores } = indicadores.entregas_por_repartidor;
  const { activas, registradas, pendientes, suspendidas } = indicadores.activas_frente_a_registradas;

  return (
    <>
      <TarjetaDelIndicador
        titulo={TEXTOS.activasFrenteARegistradas}
        testID="indicador-activas-frente-a-registradas"
        descarga={{ reporte: 'lavanderias-activas-frente-a-registradas', rango }}
      >
        <IndicadorDestacado
          titulo={TEXTOS.lavanderiasActivas}
          valor={activasDeRegistradas(activas, registradas)}
          detalle={lasQueNoOperan(pendientes, suspendidas)}
          testID="lavanderias-activas"
        />
        <NotaDelIndicador>{TEXTOS.hoySinElRango}</NotaDelIndicador>
        <RenglonQueEspera
          etiqueta={TEXTOS.queEsActiva}
          dds={DD_DE_LOS_INDICADORES.queEsActiva}
          testID="espera-que-es-activa"
        />
      </TarjetaDelIndicador>
      <TarjetaDelIndicador
        titulo={TEXTOS.calificacionPorLavanderia}
        testID="indicador-calificacion-por-lavanderia"
        descarga={{ reporte: 'calificacion-por-lavanderia', rango }}
      >
        <RankingConSemaforo
          lugares={lavanderias.map((lavanderia) => ({
            clave: lavanderia.id_publico,
            lugar: lavanderia.lugar,
            nombre: lavanderia.lavanderia,
            calificacion: lavanderia.promedio === null ? null : calificacionEnTexto(lavanderia.promedio),
            semaforo:
              lavanderia.semaforo === null || lavanderia.semaforo_texto === null
                ? null
                : { color: lavanderia.semaforo, texto: lavanderia.semaforo_texto },
          }))}
        />
        {cortes ? <NotaDelIndicador>{`${cortesEnTexto(cortes)}.`}</NotaDelIndicador> : null}
        {cortes === null || cortes.provisionales ? (
          <RenglonQueEspera
            etiqueta={cortes === null ? TEXTOS.cortesDelSemaforo : TEXTOS.cortesProvisionales}
            dds={DD_DE_LOS_INDICADORES.cortesDelSemaforo}
            testID="espera-cortes-del-semaforo"
          />
        ) : null}
      </TarjetaDelIndicador>
      <TarjetaDelIndicador
        titulo={TEXTOS.entregasPorRepartidor}
        testID="indicador-entregas-por-repartidor"
        descarga={{ reporte: 'entregas-por-repartidor', rango }}
      >
        {repartidores.length === 0 ? (
          <Text style={[estilos.vacio, letra('cuerpo', 'regular')]}>{TEXTOS.sinRepartidores}</Text>
        ) : (
          <TablaComparativa
            primeraColumna={TEXTOS.repartidor}
            columnas={[{ clave: 'entregas', titulo: TEXTOS.entregas }]}
            filas={repartidores.map((repartidor) => ({
              clave: repartidor.id_publico,
              nombre: repartidor.repartidor,
              detalle: repartidor.plaza ?? TEXTOS.sinPlaza,
              cifras: { entregas: String(repartidor.entregas) },
            }))}
          />
        )}
      </TarjetaDelIndicador>
    </>
  );
}

const estilos = StyleSheet.create({
  vacio: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.cuerpo,
  },
});
