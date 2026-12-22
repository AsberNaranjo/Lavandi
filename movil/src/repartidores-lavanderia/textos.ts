// Los textos y las rutas de los repartidores de la lavandería (repartidor-E50 a E52; C-320, fuera del contrato), juntos
// para revisarlos en un solo lugar. Los nombres de los datos son los del registro (src/repartidor/textos.ts).
import type { Href } from 'expo-router';

export const RUTA_DE_MIS_REPARTIDORES: Href = '/lavanderia/repartidores';
export const RUTA_DEL_REPARTIDOR_NUEVO: Href = '/lavanderia/repartidores/nuevo';

export const TEXTOS_DE_LOS_REPARTIDORES = {
  misRepartidores: 'Mis repartidores',
  explicacion: 'Para asignarles un pedido, abre "Pedidos activos" y toca "Asignar repartidor" en el pedido.',
  cargando: 'Cargando tus repartidores…',
  sinRepartidores: 'Todavía no tienes repartidores.',
  registrarRepartidor: 'Registrar repartidor',
  queSigue:
    'Con el correo y la contraseña que escribas, tu repartidor entra a la app. La administración lo autoriza antes de que le asignes pedidos.',
  susDatos: 'Sus datos',
  suFotoDePerfil: 'Su foto de perfil',
  sinNombre: 'Repartidor sin nombre',
} as const;

const ESTADOS: Record<string, string> = {
  pendiente: 'Espera la autorización de la administración',
  activo: 'Activo: le puedes asignar pedidos',
  suspendido: 'Suspendido por la administración',
};

/** Cómo está el repartidor, en una frase. */
export function estadoEnTexto(estado: string): string {
  return ESTADOS[estado] ?? estado;
}
