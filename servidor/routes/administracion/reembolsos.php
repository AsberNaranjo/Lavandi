<?php

use App\Http\Controllers\Api\Administracion\ReembolsosController;
use Illuminate\Support\Facades\Route;

/*
 * Los reembolsos que la pasarela no hizo, para que la administración los atienda (pago-E27; tarea 6.4 de
 * openspec/changes/pago/tasks.md): el efectivo de OXXO que la pasarela no reembolsa (pago-E24; DD-148), los que se
 * quedaron sin respuesta de la pasarela y los que la pasarela rechazó. Es dinero que se le debe a una persona: parte de
 * los reportes financieros del Módulo D #6 (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3).
 *
 * Lo carga el grupo de /api/administracion de routes/api.php, que ya les da auth:sanctum, autorizar:administracion, el
 * prefijo administracion/ y el nombre administracion.: aquí no se repiten. El contrato de cada ruta está en el
 * controlador. Sin whereUlid a propósito: un valor que no es ULID responde el mismo 404 que uno que no existe.
 */
Route::get('reembolsos', [ReembolsosController::class, 'lista'])->name('reembolsos.lista');
// Resolverlo a mano, con una nota de cómo se devolvió el dinero.
Route::post('reembolsos/{reembolso}/resolucion', [ReembolsosController::class, 'resolver'])->name('reembolsos.resolver');
// Volver a pedírselo a la pasarela, con la misma llave de idempotencia.
Route::post('reembolsos/{reembolso}/reintento', [ReembolsosController::class, 'reintentar'])->name('reembolsos.reintentar');
