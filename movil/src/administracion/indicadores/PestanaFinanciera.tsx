// La pestaña Financiero de los indicadores (administracion-app-E49 y E54; imagen 48 de la Propuesta 06), con las cifras
// de GET /api/administracion/indicadores/financiero:
//
// - F-I09, los ingresos brutos de cada periodo en barras, con la regla de indicadores-E16 ("Gráfica de barras
//   agrupadas"; NSV-2026-001-v8.pdf:22:ANEXO A, Sección A.5): cada barra con el monto como lo lee el panel. Salen de la
//   misma clase que la pantalla Ingresos (App\Finanzas\Ingresos::porPeriodo()), así que cada cifra es la misma de esa
//   pantalla para el mismo rango (administracion-app-E37). Cómo se agrupan las barras espera DD-115 (indicadores-E17);
// - F-I10, las comisiones por socio y en total, en una tabla con su total al final ("Tabla detallada con total";
//   indicadores-E18; administracion-app-E54): las mismas de la pantalla Ingresos para el mismo rango
//   (src/administracion/reportes-financieros/comisiones.ts). Su regla es una lectura provisional de DD-020, y quién
//   absorbe la comisión de la pasarela, DD-013: los dos renglones van marcados por confirmar.
//
// Ninguna cifra sale de aquí: todas las da el servidor. Cada indicador lleva su "Descargar", con el rango de la pantalla
// (administracion-app-E56; imagen 48).
import { StyleSheet, Text } from 'react-native';

import { numero } from '../../configuracion/lectura';
import { GraficaDeBarras } from '../../piezas/GraficaDeBarras';
import { TablaComparativa } from '../../piezas/TablaComparativa';
import { letra } from '../../tema/letra';
import { color, tipografia } from '../../tema/theme';
import type { RangoAjustado } from '../rango/rango';
import {
  COLUMNAS_DE_LAS_COMISIONES,
  filasDeLasComisiones,
  TEXTOS_DE_LAS_COMISIONES,
} from '../reportes-financieros/comisiones';
import type { IndicadoresFinancieros } from './api';
import { NotaDelIndicador, RenglonQueEspera, TarjetaDelIndicador } from './TarjetaDelIndicador';
import { DD_DE_LOS_INDICADORES, periodoCorto, TEXTOS_DE_LOS_INDICADORES as TEXTOS } from './textos';

interface Propiedades {
  indicadores: IndicadoresFinancieros;
  /** El rango que usó el servidor: su granularidad para los periodos cortos, y el de la descarga por omisión. */
  rango: RangoAjustado;
}

export function PestanaFinanciera({ indicadores, rango }: Propiedades) {
  const { granularidad } = rango;
  const { comisiones } = indicadores;
  return (
    <>
      <TarjetaDelIndicador
        titulo={TEXTOS.ingresosBrutos}
        testID="indicador-ingresos-brutos"
        descarga={{ reporte: 'ingresos-brutos', rango }}
      >
        <NotaDelIndicador>{TEXTOS.loQueCuentanLosIngresos}</NotaDelIndicador>
        <GraficaDeBarras
          titulo={TEXTOS.ingresosBrutos}
          barras={indicadores.ingresos_brutos.periodos.map((periodo) => ({
            clave: periodo.inicio,
            etiqueta: periodoCorto(periodo.inicio, granularidad),
            etiquetaCompleta: periodo.periodo,
            // El alto, del monto en pesos que da el servidor ("350.00"); encima, el monto como lo lee el panel.
            valor: numero(periodo.ingresos) ?? 0,
            texto: periodo.ingresos_texto,
          }))}
        />
        <RenglonQueEspera
          etiqueta={TEXTOS.comoSeAgrupanLasBarras}
          dds={DD_DE_LOS_INDICADORES.comoSeAgrupanLasBarras}
          testID="espera-como-se-agrupan-las-barras"
        />
      </TarjetaDelIndicador>
      <TarjetaDelIndicador
        titulo={TEXTOS.comisiones}
        testID="indicador-comisiones"
        descarga={{ reporte: 'comisiones-por-socio', rango }}
      >
        <NotaDelIndicador>{TEXTOS_DE_LAS_COMISIONES.comoSeCalcula}</NotaDelIndicador>
        {comisiones.lavanderias.length === 0 ? (
          <Text style={[estilos.vacio, letra('cuerpo', 'regular')]}>{TEXTOS_DE_LAS_COMISIONES.sinPedidos}</Text>
        ) : (
          <TablaComparativa
            primeraColumna={TEXTOS_DE_LAS_COMISIONES.lavanderia}
            columnas={COLUMNAS_DE_LAS_COMISIONES}
            filas={filasDeLasComisiones(comisiones)}
            testID="tabla-de-comisiones"
          />
        )}
        <RenglonQueEspera
          etiqueta={TEXTOS.comoSeCalculaLaComision}
          dds={DD_DE_LOS_INDICADORES.comoSeCalculaLaComision}
          testID="espera-como-se-calcula-la-comision"
        />
        <RenglonQueEspera
          etiqueta={TEXTOS.comisionDeLaPasarela}
          dds={DD_DE_LOS_INDICADORES.comisionDeLaPasarela}
          testID="espera-comision-de-la-pasarela"
        />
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
