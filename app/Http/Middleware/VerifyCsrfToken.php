<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        'api/pos',
        'api/pos/*',
        'api/pedido',
        'api/pedido/*',
        'api/wompi/webhook*',
        'api/pagos/*',
        'ventas-acuse-recibo/procesar',
        'ventas-acuse-recibo',
    ];
}
