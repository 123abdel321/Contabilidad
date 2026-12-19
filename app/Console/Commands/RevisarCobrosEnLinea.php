<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use App\Models\Empresas\CobroEnLinea;
use App\Http\Services\CobroEnLineaService;
use App\Http\Services\ReciboEnLineaService;

/** Confirma los pagos cuyo aviso no llegó y reintenta los recibos que quedaron pendientes. */
class RevisarCobrosEnLinea extends Command
{
    protected $signature = 'pagos:revisar';

    protected $description = 'Revisa los cobros en línea pendientes de todas las empresas';

    public function handle(CobroEnLineaService $cobros, ReciboEnLineaService $recibos)
    {
        // PSE o efectivo pueden tardar días; lo que nadie empezó a pagar se deja al vencer
        $abiertos = CobroEnLinea::whereIn('estado', ['pendiente', 'rechazado'])
            ->where('created_at', '>', now()->subDays(8))
            ->where(fn ($q) => $q->whereNotNull('transaccion_id')->orWhere('vence', '>', now()->subDay()))
            ->orderBy('id');

        foreach ($abiertos->cursor() as $cobro) {
            // Los primeros 2 minutos los atiende la página de resultado; los de más de 3 horas, una vez por hora
            $minutos = $cobro->created_at->diffInMinutes(now());
            if ($minutos < 2 || ($minutos > 180 && now()->minute >= 5)) continue;

            $this->intentar($cobro, fn () => $cobros->verificar($cobro));
        }

        CobroEnLinea::where('estado', 'pendiente')->whereNull('transaccion_id')->where('vence', '<', now()->subDay())->update(['estado' => 'vencido']);

        foreach (CobroEnLinea::where('contable', 'pendiente')->where('contable_intentos', '<', 30)->orderBy('id')->cursor() as $cobro) {
            $this->intentar($cobro, fn () => $recibos->contabilizar($cobro));
        }

        return self::SUCCESS;
    }

    private function intentar(CobroEnLinea $cobro, callable $accion): void
    {
        try {
            $accion();
        } catch (\Throwable $e) {
            Log::warning('[Cobro en línea] Revisión fallida', ['cobro' => $cobro->id, 'error' => $e->getMessage()]);
        }
    }
}
