<?php

namespace App\Http\Middleware;

use Closure;

/**
 * Rutas /web/gestion/* del constructor de sitios: crear, editar y eliminar familias y productos.
 * Va DESPUÉS de WebCatalogo (que ya fijó la empresa del token y validó el acceso del usuario).
 *
 * Exige que el token web tenga la habilidad 'web:gestion', que solo se agrega cuando el usuario
 * conecta su sitio pidiendo gestión (POST /web/token con gestion=true). Los permisos de cada acción
 * (productos create, familias delete…) se revisan en WebGestionController contra la empresa del token.
 */
class WebGestion
{
    public const HABILIDAD = 'web:gestion';

    public function handle($request, Closure $next)
    {
        $token = $request->user()?->currentAccessToken();

        if (!$token || !in_array(self::HABILIDAD, $token->abilities ?? [], true)) {
            return response()->json([
                'success' => false,
                'codigo' => 'sin_gestion',
                'message' => 'El token web no tiene permiso de gestión. Vuelve a conectar el sitio para habilitarlo.',
            ], 403);
        }

        return $next($request);
    }
}
