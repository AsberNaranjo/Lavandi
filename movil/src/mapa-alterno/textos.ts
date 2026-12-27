// Los textos del mapa alterno (ADR-0009, adenda del 2026-12-14), juntos para revisarlos en un solo lugar. Ninguno trae
// el nombre del producto ni el dominio (CLAUDE.md §5).
export const TEXTOS_DEL_MAPA_ALTERNO = {
  // Cuando el mapa no carga, casi siempre por falta de internet: Leaflet y las teselas llegan por la red.
  sinConexion: 'No pudimos cargar el mapa. Revisa tu conexión a internet.',
  intentarDeNuevo: 'Intentar de nuevo',
  // Lo que dice el lector de pantalla del punto de la persona, el que los mapas nativos pintan con showsUserLocation.
  estasAqui: 'Estás aquí',
} as const;
