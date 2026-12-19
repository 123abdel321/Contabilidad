<?php

namespace App\Http\Services;

use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Helpers\Extracto;
use App\Helpers\Pasarelas\PasarelaException;
//MODELS
use App\Models\Empresas\Empresa;
use App\Models\Empresas\CobroEnLinea;
use App\Models\Empresas\PasarelaEmpresa;
use App\Models\Sistema\Nits;
use App\Models\Sistema\PlanCuentasTipo;

/**
 * Cobros en línea de las empresas a sus clientes: qué debe el cliente, abrir el cobro y confirmar el pago.
 * El recibo contable lo hace ReciboEnLineaService.
 */
class CobroEnLineaService
{
    private const MINIMOS = ['wompi' => 1500, 'mercadopago' => 1000];

    public function __construct(private ReciboEnLineaService $recibos)
    {
    }

    /** Conecta 'sam' con la base de la empresa. */
    public static function usarEmpresa(Empresa $empresa): void
    {
        if (config('database.connections.sam.database') !== $empresa->token_db) {
            setDBInConnection('sam', $empresa->token_db);
        }
    }

    /**
     * Documentos pendientes del cliente, del más antiguo al más nuevo. Es la misma consulta de la captura de recibos.
     * Cada uno: clave, id_cuenta, cuenta, documento_referencia, fecha, dias, saldo.
     */
    public static function pendientes(int $idNit): Collection
    {
        return (new Extracto(
            $idNit,
            [PlanCuentasTipo::TIPO_CUENTA_CXC, PlanCuentasTipo::TIPO_CUENTA_ANTICIPO_PROVEEDORES_XC],
            null,
            Carbon::now()->endOfDay()->format('Y-m-d H:i:s')
        ))->actual()->get()
            ->filter(fn ($e) => intval($e->saldo) > 0)
            ->map(fn ($e) => [
                'clave' => self::clave($e->id_cuenta, $e->documento_referencia),
                'id_cuenta' => (int) $e->id_cuenta,
                'cuenta' => $e->nombre_cuenta,
                'documento_referencia' => $e->documento_referencia,
                'fecha' => Carbon::parse($e->fecha_manual)->format('Y-m-d'),
                'dias' => (int) $e->dias_cumplidos,
                'saldo' => round((float) $e->saldo, 2),
            ])
            ->sortBy([['fecha', 'asc'], ['documento_referencia', 'asc']])
            ->values();
    }

    public static function clave($idCuenta, $documentoReferencia): string
    {
        return md5($idCuenta . '|' . $documentoReferencia); // sin espacios que un middleware pueda recortar
    }

    /**
     * Abre el cobro en la pasarela y devuelve la dirección para pagar.
     * $documentos: los que eligió el cliente, ya buscados en la base. $valor: null para pagarlos completos.
     */
    public function abrir(Empresa $empresa, PasarelaEmpresa $cuenta, Nits $nit, Collection $documentos, ?int $valor, string $enlace, bool $conDatos): string
    {
        $total = (int) floor(round($documentos->sum('saldo'), 2)); // las pasarelas cobran en pesos enteros
        $valor ??= $total;
        $minimo = self::MINIMOS[$cuenta->pasarela];

        if ($valor > $total) throw new PasarelaException('El valor supera el saldo de los documentos elegidos.');
        if ($valor < $minimo) throw new PasarelaException("El pago mínimo con {$cuenta->nombre} es de $" . number_format($minimo, 0, ',', '.') . '.');

        // Del más antiguo al más nuevo, hasta donde alcance
        $resta = $valor;
        $detalle = [];
        foreach ($documentos as $d) {
            $abono = round(min($resta, $d['saldo']), 2);
            if ($abono <= 0) break;
            $detalle[] = ['id_cuenta' => $d['id_cuenta'], 'documento_referencia' => $d['documento_referencia'], 'valor' => $abono];
            $resta = round($resta - $abono, 2);
        }

        $cobro = CobroEnLinea::create([
            'codigo' => Str::random(40),
            'referencia' => "PERP-{$empresa->id}-" . Str::upper(Str::random(20)),
            'id_empresa' => $empresa->id,
            'pasarela' => $cuenta->pasarela,
            'modo' => $cuenta->modo,
            'id_nit' => $nit->id,
            'nombre_nit' => mb_substr((string) $nit->nombre_completo, 0, 190),
            'valor' => $valor,
            'detalle' => $detalle,
            'enlace' => $enlace,
            'vence' => Carbon::now()->addHour(),
        ]);

        try {
            return $cuenta->cliente()->abrir([
                'referencia' => $cobro->referencia,
                'titulo' => 'Pago a ' . ($empresa->razon_social ?: $empresa->nombre),
                'valor' => $valor,
                'vence' => $cobro->vence,
                'volver' => self::url("pago-documento/{$cobro->codigo}"),
                'avisos' => self::url("api/pagos/mercadopago/{$empresa->id}"),
                // Con un enlace sin firma no se entregan los datos del cliente
                'nombre' => $conDatos ? $cobro->nombre_nit : null,
                'email' => $conDatos && filter_var($nit->email, FILTER_VALIDATE_EMAIL) ? $nit->email : null,
            ]);
        } catch (\Throwable $e) {
            $cobro->delete();
            Log::error('[Cobro en línea] No se pudo abrir', ['empresa' => $empresa->id, 'pasarela' => $cuenta->pasarela, 'error' => $e->getMessage()]);
            throw new PasarelaException("{$cuenta->nombre} no está disponible en este momento. Intenta de nuevo en unos minutos.");
        }
    }

    public static function url(string $ruta): string
    {
        return app()->environment('local') ? url($ruta) : rtrim(config('app.url'), '/') . '/' . $ruta;
    }

    /** Pregunta a la pasarela cómo va el cobro y aplica la respuesta. */
    public function verificar(CobroEnLinea $cobro): CobroEnLinea
    {
        $cuenta = $cobro->cuenta();

        // Si la empresa cambió de ambiente, las llaves nuevas no conocen este cobro
        if ($cuenta && $cuenta->modo === $cobro->modo && ($tx = $cuenta->cliente()->porReferencia($cobro->referencia))) {
            $this->aplicar($cobro, $tx);
        }

        return $cobro->refresh();
    }

    /**
     * Aplica lo que respondió la pasarela. Es repetible: el aviso, el regreso del cliente y la revisión
     * periódica pueden llegar a la vez y el recibo se hace una sola vez.
     */
    public function aplicar(CobroEnLinea $cobro, array $tx): void
    {
        $porContabilizar = DB::connection('clientes')->transaction(function () use ($cobro, $tx) {
            $c = CobroEnLinea::lockForUpdate()->find($cobro->id);

            if ($tx['referencia'] !== $c->referencia || $tx['moneda'] !== 'COP' || $tx['centavos'] !== (int) round($c->valor * 100)) {
                Log::warning('[Cobro en línea] El pago no coincide con el cobro', ['cobro' => $c->id, 'tx' => $tx]);
                return false;
            }

            if ($c->estado === 'anulado') return false;
            // Los avisos pueden llegar en desorden: de aprobado solo se pasa a anulado
            if ($c->estado === 'aprobado' && $tx['estado'] !== 'anulado') return $c->contable === 'pendiente';

            $c->estado = $tx['estado'];
            $c->transaccion_id = $tx['id'];
            $c->metodo = $tx['metodo'];

            if ($tx['estado'] === 'aprobado') {
                $c->pagado_en = Carbon::now();
                // Con llaves de prueba nadie pagó: no puede bajar la cartera
                $c->contable = $c->modo === 'produccion' || config('services.pagos.contabilizar_pruebas') ? 'pendiente' : 'prueba';
            } elseif ($tx['estado'] === 'anulado' && $c->contable === 'pendiente') {
                $c->contable = null;
            }

            $c->save();

            return $c->contable === 'pendiente';
        });

        if ($porContabilizar) $this->recibos->contabilizar($cobro);
    }
}
