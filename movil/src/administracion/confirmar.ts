// La confirmación de una acción de la administración (suspender, dar de baja, dar de alta, bloquear, mandar un aviso,
// conciliar…), con el diálogo del sistema de cada teléfono, como "Cerrar sesión" (src/sesion/CerrarSesion.tsx) y
// "Eliminar mi cuenta" (src/perfil-usuario/BorrarCuenta.tsx): el título, el texto, "Cancelar" y el botón de la acción.
// Con "Cancelar" no pasa nada. Es la de toda la app (src/piezas/confirmar.ts), que también usan los botones de los
// pedidos de los socios.
export { confirmar, type Confirmacion } from '../piezas/confirmar';
