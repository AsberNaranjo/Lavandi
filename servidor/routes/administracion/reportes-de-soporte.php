<?php

/*
 * Los reportes del formulario de Soporte (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #16), en la API de la
 * administración: hallazgo M13, con la lectura provisional de DD-108 (el reporte le llega a la administración). El
 * contrato está en el controlador. Lo carga el grupo de /api/administracion de routes/api.php, que ya les da
 * auth:sanctum, autorizar:administracion, el prefijo administracion/ y el nombre administracion.: aquí no se repiten.
 */

use App\Http\Controllers\Api\Administracion\ReportesDeSoporteController;
use Illuminate\Support\Facades\Route;

// Sin whereUlid a propósito: un valor que no es ULID responde el mismo 404 que un reporte que no existe.
Route::get('reportes-de-soporte', [ReportesDeSoporteController::class, 'lista'])->name('reportes-de-soporte.lista');
Route::get('reportes-de-soporte/{reporte}', [ReportesDeSoporteController::class, 'mostrar'])->name('reportes-de-soporte.mostrar');
// Lo marca atendido (POST); no se desmarca.
Route::post('reportes-de-soporte/{reporte}/atencion', [ReportesDeSoporteController::class, 'atender'])
    ->name('reportes-de-soporte.atender');
