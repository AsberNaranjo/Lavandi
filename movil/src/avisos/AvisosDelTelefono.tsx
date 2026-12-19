// Los avisos del teléfono mientras haya una sesión del usuario (avisos-E03; ADR-0008). Va en la raíz de la app
// (app/_layout.tsx), dentro de la sesión, y no pinta nada: con la sesión de una cuenta de usuario y los avisos
// disponibles, deja el teléfono registrado en la api (src/avisos/telefono.ts); al cerrarse la sesión, deja de hacerlo.
//
// La cuenta de usuario, por los avisos de sus pedidos, y la de repartidor, por el aviso de un pedido que se le asigna
// (repartidor-E14; avisos-E20; lectura provisional de DD-054, la recomendación de Claude: la DD sigue abierta). La
// lavandería todavía no (avisos-E19): la api no registra su teléfono.
//
// Al tocar el aviso de un pedido asignado, el repartidor llega a la lista de sus pedidos (src/avisos/asignacion.ts).
import { router } from 'expo-router';
import { useEffect } from 'react';

import { RUTA_DE_LOS_PEDIDOS_DEL_REPARTIDOR } from '../repartidor/rutas';
import { useSesion } from '../sesion/ProveedorDeSesion';
import { alTocarElAvisoDeAsignacion } from './asignacion';
import { avisosDisponibles } from './firebase';
import { vigilarElTelefono } from './telefono';

/** Los módulos cuya cuenta registra su teléfono para recibir avisos. */
const MODULOS_CON_AVISOS: readonly unknown[] = ['usuario', 'repartidor'];

export function AvisosDelTelefono(): null {
  const { estado, token, modulo } = useSesion();

  useEffect(() => {
    if (estado !== 'con-sesion' || !MODULOS_CON_AVISOS.includes(modulo) || !token || !avisosDisponibles()) {
      return;
    }
    return vigilarElTelefono(token);
  }, [estado, token, modulo]);

  useEffect(() => {
    if (estado !== 'con-sesion' || modulo !== 'repartidor' || !avisosDisponibles()) {
      return;
    }
    return alTocarElAvisoDeAsignacion(() => router.dismissTo(RUTA_DE_LOS_PEDIDOS_DEL_REPARTIDOR));
  }, [estado, modulo]);

  return null;
}
