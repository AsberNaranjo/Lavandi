<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Prenda;
use Illuminate\Http\JsonResponse;

/**
 * El catálogo de prendas de la libreta de EL CLIENTE, para que la persona diga qué lleva en su pedido (C-298 y C-299;
 * App\Pedidos\PrendasDelPedido). Es el mismo para todas las plazas y no tiene datos personales. Lo carga
 * pedidos:cargar-prendas.
 *
 * Contrato para la app:
 *
 *     GET /api/catalogos/prendas
 *     Authorization: Bearer <token de la sesión>        (auth:sanctum y autorizar:usuario)
 *
 *     200
 *     {
 *       "prendas": [
 *         {
 *           "id_publico": "01jd8x6m3v2c9q4w5e7r8t0y1p",   el que manda POST /api/pedidos en "prendas"
 *           "grupo": "lavanderia" | "tintoreria",        lavandería y planchaduría (lavado estándar y con planchado)
 *                                                        o tintorería (lavado en seco)
 *           "nombre": "Pantalones",
 *           "variante": "Mezclilla" | "",                vacía si la libreta no le pone variante
 *           "forma_cobro": "kilo" | "pieza",
 *           "peso_kg": "0.600" | null,                   el teórico de una pieza, en texto con tres decimales: las
 *                                                        que se cobran por kilo
 *           "precio_pieza": "120.00" | null              en pesos, con dos decimales: las que se cobran por pieza
 *         }
 *       ]                                                solo las activas, en el orden de la libreta: primero
 *     }                                                  lavandería y planchaduría, luego tintorería. Vacía si no se
 *                                                        ha cargado la libreta
 *
 *     401  { "message": "Unauthenticated." }            sin sesión
 *     403  { "message": "Esta cuenta no tiene acceso." }  la cuenta no tiene el rol de usuario
 */
class CatalogoDePrendasController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $prendas = Prenda::query()->delCatalogo()->get()->map(fn (Prenda $prenda): array => [
            'id_publico' => $prenda->id_publico,
            'grupo' => $prenda->grupo,
            'nombre' => $prenda->nombre,
            'variante' => $prenda->variante,
            'forma_cobro' => $prenda->forma_cobro,
            'peso_kg' => $prenda->peso_kg,
            'precio_pieza' => $prenda->precio_pieza,
        ]);

        return response()->json(['prendas' => $prendas->values()->all()]);
    }
}
