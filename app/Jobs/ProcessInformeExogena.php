<?php

namespace App\Jobs;

use Exception;
use Throwable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Events\PrivateMessageEvent;
//MODELS
use App\Models\Sistema\Nits;
use App\Models\Empresas\Empresa;
use App\Models\Informes\InfExogena;
use App\Models\Sistema\PlanCuentas;
use App\Models\Sistema\ExogenaFormato;
use App\Models\Sistema\ExogenaFormatoConcepto;

class ProcessInformeExogena implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const ERROR      = 0;
    public const GENERANDO  = 1;
    public const FINALIZADO = 2;

    private const CAMPOS_TERCERO = [
        'tipo_documento', 'numero_documento', 'digito_verificacion', 'primer_apellido',
        'segundo_apellido', 'primer_nombre', 'otros_nombres', 'razon_social',
        'direccion', 'departamento', 'municipio', 'pais',
    ];

    public $timeout = 600;
    public $tries   = 1;          // un informe fallido no se reintenta solo

    public $request;
    public $id_usuario;
    public $id_empresa;
    public $id_exogena;

    private ?Empresa $empresa = null;
    private array $filtros = [];
    private ?ExogenaFormato $formato = null;
    private $columnas;            // Collection keyBy id
    private $hijasPorBase;        // Collection: id columna base => columnas porcentaje
    private $conceptos;           // [id => nombre]
    private array $camposTercero = [];
    private array $filas = [];

    public function __construct($request, $id_usuario, $id_empresa, $id_exogena)
    {
        $this->request    = $request;
        $this->id_usuario = $id_usuario;
        $this->id_empresa = $id_empresa;
        $this->id_exogena = $id_exogena;
    }

    public function handle()
    {
        $this->empresa = Empresa::findOrFail($this->id_empresa);

        copyDBConnection('sam', 'sam');
        setDBInConnection('sam', $this->empresa->token_db);

        $this->filtros = [
            'year'        => (int) ($this->request['year'] ?? 0),
            'id_formato'  => $this->request['id_formato'] ?? null,
            'id_concepto' => $this->request['id_concepto'] ?? null,
            'id_nit'      => $this->request['id_nit'] ?? null,
        ];

        $this->cargarConfiguracion();
        $this->procesarMovimientos();      // todo en memoria, sin transacción abierta

        $filas = array_values($this->filas);

        DB::connection('informes')->transaction(function () use ($filas) {
            foreach (array_chunk($filas, 200) as $chunk) {
                DB::connection('informes')->table('inf_exogena_detalles')->insert($chunk);
            }

            InfExogena::where('id', $this->id_exogena)->update(['estado' => self::FINALIZADO]);
        });

        $this->notificar('exito', 'Informe generado', count($filas)
            ? 'Informe generado con exito!'
            : 'Informe generado, pero no hay movimientos para esos filtros.');

        Log::info(['informe' => 'Exogena', 'empresa' => $this->empresa->token_db,
                   'usuario' => $this->id_usuario, 'filas' => count($filas)]);
    }

    /* ---------------------------------------------------------------- */

    private function cargarConfiguracion(): void
    {
        $this->formato = ExogenaFormato::with('columnas')->findOrFail($this->filtros['id_formato']);

        $this->columnas     = $this->formato->columnas->keyBy('id');
        $this->hijasPorBase = $this->formato->columnas->whereNotNull('id_columna_porcentaje_base')
            ->groupBy('id_columna_porcentaje_base');

        $this->conceptos = ExogenaFormatoConcepto::where('id_exogena_formato', $this->formato->id)
            ->pluck('concepto', 'id');

        $this->camposTercero = array_values(array_filter(
            self::CAMPOS_TERCERO,
            fn ($campo) => (bool) $this->formato->{$campo}
        ));
    }

    /**
     * Una fila por (nit, cuenta) solo de cuentas configuradas con este formato.
     * debito/credito/saldo = movimiento del año; saldo_anterior = antes del año.
     */
    private function movimientosQuery()
    {
        $ini = $this->filtros['year'] . '-01-01';
        $fin = ($this->filtros['year'] + 1) . '-01-01';

        return DB::connection('sam')->table('documentos_generals AS DG')
            ->join('plan_cuentas AS PC', 'PC.id', '=', 'DG.id_cuenta')
            ->where('PC.id_exogena_formato', $this->formato->id)
            ->whereNotNull('PC.id_exogena_formato_columna')
            ->where('DG.fecha_manual', '<', $fin)
            ->when($this->filtros['id_concepto'], fn ($q, $v) => $q->where('PC.id_exogena_formato_concepto', $v))
            ->when($this->filtros['id_nit'], fn ($q, $v) => $q->where('DG.id_nit', $v))
            ->selectRaw('DG.id_nit, DG.id_cuenta,
                SUM(CASE WHEN DG.fecha_manual >= ? THEN DG.debito ELSE 0 END) AS debito,
                SUM(CASE WHEN DG.fecha_manual >= ? THEN DG.credito ELSE 0 END) AS credito,
                SUM(CASE WHEN DG.fecha_manual >= ? THEN DG.debito - DG.credito ELSE 0 END) AS saldo,
                SUM(CASE WHEN DG.fecha_manual <  ? THEN DG.debito - DG.credito ELSE 0 END) AS saldo_anterior',
                [$ini, $ini, $ini, $ini])
            ->groupBy('DG.id_nit', 'DG.id_cuenta')
            ->orderBy('DG.id_nit')
            ->orderBy('DG.id_cuenta');
    }

    private function procesarMovimientos(): void
    {
        $this->movimientosQuery()->chunk(500, function ($movimientos) {
            $nits = Nits::with(['pais', 'departamento', 'ciudad', 'tipo_documento'])
                ->whereIn('id', $movimientos->pluck('id_nit')->unique()->all())
                ->get()->keyBy('id');

            $cuentas = PlanCuentas::with('impuesto')
                ->whereIn('id', $movimientos->pluck('id_cuenta')->unique()->all())
                ->get()->keyBy('id');

            foreach ($movimientos as $mov) {
                $this->acumular($mov, $nits->get($mov->id_nit), $cuentas->get($mov->id_cuenta));
            }
        });
    }

    private function acumular($mov, $nit, ?PlanCuentas $cuenta): void
    {
        if (!$nit || !$cuenta) return;

        $columna = $this->columnas->get($cuenta->id_exogena_formato_columna);

        if (!$columna) {
            throw new Exception(
                "La columna de la cuenta {$cuenta->cuenta} no existe en el formato {$this->formato->formato}."
            );
        }

        $campo = ((int) $columna->naturaleza === PlanCuentas::DEBITO) ? 'debito' : 'credito';
        $valor = (float) ($columna->saldo ? $mov->saldo : $mov->{$campo});

        if ($columna->acumulado) {
            $valor += (float) $mov->saldo_anterior;
        }

        if ($columna->saldo && $columna->naturaleza && $cuenta->naturaleza_cuenta) {
            $valor *= -1;
        }

        if (round($valor, 2) == 0) return;

        $clave = "{$mov->id_nit}-{$cuenta->id_exogena_formato_concepto}";
        $this->filas[$clave] ??= $this->filaBase($nit, $cuenta);
        $this->filas[$clave][$columna->columna] += $valor;

        // Columnas que son "base" calculada a partir de esta (valor / % impuesto)
        foreach ($this->hijasPorBase->get($columna->id, []) as $hija) {
            $porcentaje = (float) ($cuenta->impuesto->porcentaje ?? 0);

            if ($porcentaje <= 0) {
                throw new Exception(
                    "La cuenta {$cuenta->cuenta} necesita un impuesto con porcentaje mayor a 0 para calcular la columna {$hija->nombre}."
                );
            }

            $this->filas[$clave][$hija->columna] += round($valor / ($porcentaje / 100), 2);
        }
    }

    private function filaBase($nit, PlanCuentas $cuenta): array
    {
        $fila = array_fill_keys($this->columnas->pluck('columna')->all(), 0);

        $tercero = [
            'tipo_documento'      => $nit->tipo_documento?->nombre,
            'numero_documento'    => $nit->numero_documento,
            'digito_verificacion' => $nit->digito_verificacion,
            'primer_apellido'     => $nit->primer_apellido,
            'segundo_apellido'    => $nit->segundo_apellido,
            'primer_nombre'       => $nit->primer_nombre,
            'otros_nombres'       => $nit->otros_nombres,
            'razon_social'        => $nit->razon_social,
            'direccion'           => $nit->direccion,
            'departamento'        => $nit->departamento?->nombre,
            'municipio'           => $nit->ciudad?->nombre,
            'pais'                => $nit->pais?->nombre,
        ];

        foreach ($this->camposTercero as $c) {
            $fila[$c] = $tercero[$c];
        }

        return $fila + [
            'id_exogena'                  => $this->id_exogena,
            'id_exogena_formato'          => $this->formato->id,
            'id_exogena_formato_concepto' => $cuenta->id_exogena_formato_concepto,
            'id_nit'                      => $nit->id,
            'concepto'                    => $this->conceptos[$cuenta->id_exogena_formato_concepto] ?? null,
            'cuenta'                      => "{$cuenta->cuenta} - {$cuenta->nombre}",
            'created_by'                  => $this->id_usuario,
            'updated_by'                  => $this->id_usuario,
            'created_at'                  => now(),
            'updated_at'                  => now(),
        ];
    }

    /* ---------------------------------------------------------------- */

    private function notificar(string $tipo, string $titulo, string $mensaje): void
    {
        $token = $this->empresa?->token_db ?? Empresa::find($this->id_empresa)?->token_db ?? 'unknown';

        event(new PrivateMessageEvent("informe-exogena-{$token}_{$this->id_usuario}", [
            'tipo'       => $tipo,
            'titulo'     => $titulo,
            'mensaje'    => $mensaje,
            'id_exogena' => $this->id_exogena,
            'autoclose'  => false,
        ]));
    }

    public function failed(Throwable $exception)
    {
        InfExogena::where('id', $this->id_exogena)->update(['estado' => self::ERROR]);

        $this->notificar('error', 'Error en proceso', 'Error al generar el informe: ' . $exception->getMessage());

        Log::error('Error en ProcessInformeExogena: ' . $exception->getMessage(), [
            'exception'  => $exception,
            'request'    => $this->request,
            'user_id'    => $this->id_usuario,
            'empresa_id' => $this->id_empresa,
        ]);
    }
}