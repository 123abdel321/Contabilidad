<?php

namespace App\Http\Controllers\Web;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Http\Middleware\WebCatalogo;
use App\Http\Middleware\WebGestion;
//MODELS
use App\Models\Empresas\Empresa;

/**
 * Tokens web por empresa para el constructor de sitios (Portafolio Web).
 *
 * El token web:
 *  - lleva la empresa fijada (abilities: ['web:catalogo', 'empresa:{id}']), así no depende de users.has_empresa;
 *  - solo abre las rutas /web/* (ver Sanctum::authenticateAccessTokensUsing en AppServiceProvider);
 *  - con gestion=true lleva además 'web:gestion': abre /web/gestion/* (crear, editar y eliminar familias y productos,
 *    siempre sujeto a los permisos del usuario en esa empresa).
 */
class WebTokenController extends Controller
{
    private const PREFIJO_NOMBRE = 'web_catalogo';

    /**
     * POST /web/token  (token normal del usuario + empresa seleccionada)
     * Crea un token web para la empresa seleccionada. Si ya existía uno con el mismo
     * "sitio" para esta empresa, lo revoca (reemplazo).
     */
    public function crear(Request $request)
    {
        $user = $request->user();

        $empresa = Empresa::where('token_db', $user->has_empresa)->first();
        if (!$empresa) {
            return response()->json([
                'success' => false,
                'message' => 'Para generar el token web debes seleccionar una empresa.',
            ], 402);
        }

        // Identificador libre del sitio (ej. subdominio) para poder reemplazar su token sin tocar otros sitios
        $sitio = preg_replace('/[^a-z0-9._-]/', '', strtolower((string) $request->get('sitio', '')));
        $sitio = substr($sitio, 0, 60);
        $nombre = self::PREFIJO_NOMBRE . ($sitio !== '' ? ":{$sitio}" : '');
        $habilidadEmpresa = "empresa:{$empresa->id}";

        $user->tokens()
            ->where('name', $nombre)
            ->get()
            ->filter(fn ($token) => in_array($habilidadEmpresa, $token->abilities ?? [], true))
            ->each->delete();

        $habilidades = [WebCatalogo::HABILIDAD, $habilidadEmpresa];
        if ($request->boolean('gestion')) {
            $habilidades[] = WebGestion::HABILIDAD;
        }

        $token = $user->createToken($nombre, $habilidades)->plainTextToken;

        return response()->json([
            'success' => true,
            'token' => $token,
            'gestion' => in_array(WebGestion::HABILIDAD, $habilidades, true),
            'empresa' => [
                'id' => $empresa->id,
                'nombre' => $empresa->razon_social ?: $empresa->nombre,
            ],
            'message' => 'Token web creado con exito!'
        ]);
    }

    /**
     * DELETE /web/token  (con el mismo token web)
     * El sitio revoca su propio token cuando el cliente lo quita o lo reemplaza.
     */
    public function revocar(Request $request)
    {
        $token = $request->user()->currentAccessToken();

        if (!WebCatalogo::esTokenWeb($token)) {
            return response()->json([
                'success' => false,
                'message' => 'Esta ruta requiere un token web de Portafolio ERP.',
            ], 401);
        }

        $token->delete();

        return response()->json([
            'success' => true,
            'message' => 'Token web revocado con exito!'
        ]);
    }
}
