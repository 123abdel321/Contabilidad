<?php

namespace App\Providers;

use Laravel\Sanctum\Sanctum;
use App\Http\Middleware\WebCatalogo;
use Illuminate\Support\Facades\Event;
use Laravel\Horizon\Events\JobFailed;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Notification;
use Illuminate\Database\Eloquent\Relations\Relation;
//MODELS FAC
use App\Models\Sistema\FacMovimientoInventarios;
use App\Models\Sistema\FacDocumentos;
use App\Models\Sistema\FacProductos;
use App\Models\Sistema\FacCompras;
use App\Models\Sistema\FacVentas;
//MODELS CON
use App\Models\Sistema\ConPagos;
use App\Models\Sistema\ConGastos;
use App\Models\Sistema\ConRecibos;
//MODELS NOM
use App\Models\Sistema\Nomina\NomPeriodoPagos;


class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Relation::morphMap([
            '1' => FacProductos::class,
			'2' => FacDocumentos::class,
			'3' => FacCompras::class,
			'4' => FacVentas::class,
			'5' => FacMovimientoInventarios::class,
            '6' => ConRecibos::class,
            '7' => ConGastos::class,
            '8' => ConPagos::class,
            '9' => NomPeriodoPagos::class,
		]);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        // Los tokens web del constructor de sitios (abilities 'web:catalogo') solo abren sus rutas.
        // Sin esto, un token web pasaría auth:sanctum en TODO el API (ventas, nómina, seleccionar-empresa...).
        Sanctum::authenticateAccessTokensUsing(function ($accessToken, bool $isValid) {
            if (!$isValid || !WebCatalogo::esTokenWeb($accessToken)) {
                return $isValid;
            }
            $request = request();
            return ($request->isMethod('GET') && $request->is('api/web/productos', 'api/web/productos/*', 'api/web/familias', 'api/web/indice'))
                || ($request->isMethod('DELETE') && $request->is('api/web/token'))
                // Gestión del catálogo: solo tokens creados con permiso de gestión
                || ($request->is('api/web/gestion/*') && in_array(\App\Http\Middleware\WebGestion::HABILIDAD, $accessToken->abilities ?? [], true));
        });

        Event::listen(JobFailed::class, function (JobFailed $event) {
            $message = "❌ Job failed: `{$event->job->resolveName()}`\n"
                    . "Exception: {$event->exception->getMessage()}";

            \Illuminate\Support\Facades\Http::post(env('LOG_DISCORD_WEBHOOK_URL'), [
                'content' => $message,
            ]);
        });
    }
}
