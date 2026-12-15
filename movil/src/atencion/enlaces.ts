// Los enlaces para atender el pedido: abrir la dirección en el mapa del teléfono y llamar al cliente. Abren la app del
// sistema; la plataforma no la reemplaza (repartidor-E43; pedidos-lavanderia-E04).
//
// - El mapa: en iPhone, el de Apple (esquema maps:), y en Android, la app de mapas del teléfono, la de Google si está
//   (esquema geo:), como los mapas de la app (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Servicios externos). Con el
//   punto que se guardó con la dirección; sin punto, con las señas escritas. Son esquemas del sistema, no direcciones de
//   internet: la app no escribe ninguna a mano (base-E07).
// - La llamada: el marcador del teléfono con el número, sin marcarlo solo.
//
// Si el teléfono no puede abrirlo, no pasa nada: la dirección y el número siguen escritos en la pantalla.
import { Linking, Platform } from 'react-native';

import type { Punto } from './api';

/** El enlace al mapa del teléfono para ese punto, o para esas señas si no hay punto. */
export function enlaceAlMapa(punto: Punto | null, senas: string): string {
  const consulta = encodeURIComponent(punto ? `${punto.latitud},${punto.longitud}` : senas);
  if (Platform.OS === 'ios') {
    return punto ? `maps://?ll=${punto.latitud},${punto.longitud}&q=${consulta}` : `maps://?q=${consulta}`;
  }
  return punto ? `geo:${punto.latitud},${punto.longitud}?q=${consulta}` : `geo:0,0?q=${consulta}`;
}

/** El enlace al marcador del teléfono con ese número, sin espacios ni guiones. */
export function enlaceDeLlamada(telefono: string): string {
  return `tel:${telefono.replace(/[^\d+]/g, '')}`;
}

/** Abre el enlace con la app del sistema; si no se puede, no pasa nada. */
export function abrir(enlace: string): void {
  Linking.openURL(enlace).catch(() => undefined);
}
