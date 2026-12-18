<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;
use App\Http\Middleware\WebCatalogo;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';
    public const SELECT_EMPRESA = '/seleccionar-empresa';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            // Constructor web: todas las visitas de un sitio llegan desde el mismo servidor (misma IP)
            // con el mismo token. Cada token web tiene su propio cupo para no agotar el de otros
            // sitios ni el del usuario que trabaja en el ERP.
            if ($request->is('api/web/*') && $request->bearerToken()) {
                $token = PersonalAccessToken::findToken($request->bearerToken());
                if (WebCatalogo::esTokenWeb($token)) {
                    return Limit::perMinute(300)->by('web-token:' . $token->id);
                }
            }

            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
