// Lo que el historial y las estadísticas del repartidor dicen del monto (repartidor-E48): que es informativo y que el
// pago se hace fuera de la app, porque el contrato excluye del Módulo C las liquidaciones y la dispersión de pagos
// (NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3). Al repartidor de una lavandería le dice además que su pago lo acuerda
// con ella. Implementación provisional de C-318 (decisión 5 del acta del 2026-12-19); DD-019 sigue abierta.
import { Parrafo } from '../piezas/Parrafo';
import { TEXTOS_DEL_REPARTIDOR as TEXTOS } from './textos';

export function ElMontoInforma({ deUnaLavanderia }: { deUnaLavanderia: boolean }) {
  return (
    <>
      <Parrafo alineacion="inicio">{TEXTOS.esInformativo}</Parrafo>
      {deUnaLavanderia ? <Parrafo alineacion="inicio">{TEXTOS.conTuLavanderia}</Parrafo> : null}
    </>
  );
}
