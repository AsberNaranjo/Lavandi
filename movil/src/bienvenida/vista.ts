// Si la persona ya vio la bienvenida y las tres informativas (bienvenida-E02, C-225). La marca vive en el almacenamiento
// cifrado del teléfono (./almacen.ts).
import type { Href } from 'expo-router';

import { comprobarInstalacion } from '../instalacion/marca';
import { leerSiHuboSesion } from '../sesion/almacen';
import { guardarMarcaDeBienvenida, leerMarcaDeBienvenida } from './almacen';

/**
 * Si ya vio la bienvenida. Antes espera la comprobación de la instalación (registro-E32): app/index.tsx la lee al
 * arrancar a la vez que se carga la sesión, y la marca que sobrevivió a reinstalar en iPhone no debe contar. Nunca
 * falla: si el almacén cifrado no deja leer la marca, cuenta como no vista y la app muestra la bienvenida
 * (bienvenida-E01), en vez de quedarse en blanco.
 */
export async function leerBienvenidaVista(): Promise<boolean> {
  await comprobarInstalacion();
  try {
    return await leerMarcaDeBienvenida();
  } catch {
    return false;
  }
}

export async function marcarBienvenidaVista(): Promise<void> {
  await guardarMarcaDeBienvenida();
}

/** El parámetro con que el inicio de sesión saluda a quien llega por primera vez (bienvenida-E08). */
export const PARAMETRO_DE_QUIEN_LLEGA = { nueva: 'si' } as const;

/**
 * El inicio de sesión que le toca a quien no tiene sesión abierta: si en este teléfono ya hubo una sesión, el de siempre,
 * con "Hola de nuevo"; si no, el que saluda a quien llega y le ofrece primero crear su cuenta (bienvenida-E08). Nunca
 * falla.
 */
export async function inicioDeSesionQueToca(): Promise<Href> {
  return (await leerSiHuboSesion())
    ? '/inicio-de-sesion'
    : { pathname: '/inicio-de-sesion', params: PARAMETRO_DE_QUIEN_LLEGA };
}
