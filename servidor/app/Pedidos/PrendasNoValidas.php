<?php

namespace App\Pedidos;

use RuntimeException;

/**
 * La libreta de prendas no se puede cargar: no se lee, le faltan columnas, trae una hoja que no es de la libreta o un
 * número que no es número (App\Pedidos\CargaDeLasPrendas). No se carga nada.
 */
final class PrendasNoValidas extends RuntimeException {}
