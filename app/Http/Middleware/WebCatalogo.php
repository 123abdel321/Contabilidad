<?php

namespace App\Http\Middleware;

use DB;
use Config;
use Closure;
use Laravel\Sanctum\PersonalAccessToken;
//MODELS
use App\Models\Empresas\Empresa;
use App\Models\Empresas\UsuarioEmpresa;

/**
 * Rutas /web/* del constructor de sitios (Portafolio Web).
 *
 * A diferencia de ClientConnection, la empresa NO sale de users.has_empresa
 * (que cambia cada vez que el usuario selecciona otra empresa), sino del propio token:
 * abilities = ['web:catalogo', 'empresa:{id}'].
 */
class WebCatalogo
{
    public const HABILIDAD = 'web:catalogo';

    // 1: Activo, 2: Periodo de gracia. El resto (inactivo, moroso, retirado, en instalación) no publica catálogo.
    private const ESTADOS_EMPRESA_VALIDOS = [1, 2];

    public static function esTokenWeb($token): bool
    {
        return $token instanceof PersonalAccessToken
            && in_array(self::HABILIDAD, $token->abilities ?? [], true);
    }

    public static function idEmpresaDelToken(PersonalAccessToken $token): ?int
    {
        foreach ($token->abilities ?? [] as $habilidad) {
            if (is_string($habilidad) && str_starts_with($habilidad, 'empresa:')) {
                $id = (int) substr($habilidad, 8);
                return $id > 0 ? $id : null;
            }
        }
        return null;
    }

    public function handle($request, Closure $next)
    {
        $user = $request->user();
        $token = $user ? $user->currentAccessToken() : null;

        if (!self::esTokenWeb($token)) {
            return $this->error('Esta ruta requiere un token web de Portafolio ERP.', 401);
        }

        $idEmpresa = self::idEmpresaDelToken($token);
        $empresa = $idEmpresa ? Empresa::find($idEmpresa) : null;

        if (!$empresa || !$empresa->token_db) {
            return $this->error('La empresa del token no existe.', 403);
        }

        if (!in_array((int) $empresa->estado, self::ESTADOS_EMPRESA_VALIDOS, true)) {
            return $this->error('La empresa del token no está activa.', 403);
        }

        $esOwner = (int) $empresa->id_usuario_owner === (int) $user->id;
        $esUsuarioActivo = UsuarioEmpresa::where('id_usuario', $user->id)
            ->where('id_empresa', $empresa->id)
            ->where('estado', 1)
            ->exists();

        if (!$esOwner && !$esUsuarioActivo) {
            return $this->error('El usuario del token ya no tiene acceso a la empresa.', 403);
        }

        if (Config::get('database.connections.sam.database') !== $empresa->token_db) {
            if (DB::getConnections() && array_key_exists('sam', DB::getConnections())) {
                DB::purge('sam');
            }
            Config::set('database.connections.sam.database', $empresa->token_db);
        }

        $request->attributes->set('web_empresa', $empresa);

        return $next($request);
    }

    private function error(string $mensaje, int $status)
    {
        return response()->json([
            'success' => false,
            'message' => $mensaje,
        ], $status);
    }
}
