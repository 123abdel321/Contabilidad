<?php

namespace App\Helpers\Nomina;

//HELPERS
use App\Helpers\Extracto;
//MODELS
use App\Models\Sistema\Nomina\NomConceptos;
use App\Models\Sistema\Nomina\NomPeriodoPagos;
use App\Models\Sistema\Nomina\NomPeriodoPagoDetalles;
use App\Models\Sistema\Nomina\NomNovedadesGenerales;

class PrestamosNomina
{
    /**
     * Cuotas de préstamos que corresponden a este periodo.
     * La novedad es una "cuota recurrente": aplica desde fecha_inicio
     * en cada periodo, mientras exista saldo (y hasta fecha_fin, si tiene).
     */
    public static function detalles(NomPeriodoPagos $periodoPago): array
    {
        $novedades = NomNovedadesGenerales::with('concepto')
            ->where('id_empleado', $periodoPago->id_empleado)
            ->whereNotNull('documento_referencia')
            ->whereDate('fecha_inicio', '<=', $periodoPago->fecha_fin_periodo)
            ->where(function ($q) use ($periodoPago) {
                $q->whereNull('fecha_fin')
                    ->orWhereDate('fecha_fin', '>=', $periodoPago->fecha_inicio_periodo);
            })
            ->whereHas('concepto', function ($q) {
                $q->where('concepto_fijo', NomConceptos::CONCEPTO_PRESTAMO);
            })
            ->orderBy('id')
            ->get();

        $detalles = [];
        $usadoAhora = []; // por si hay dos novedades sobre el mismo préstamo

        foreach ($novedades as $novedad) {
            $documento = $novedad->documento_referencia; // "173%123456"

            $disponible = self::saldoContable($novedad)
                - self::comprometidoAntes($periodoPago, $documento)
                - ($usadoAhora[$documento] ?? 0);

            $valor = round(min((float) $novedad->valor, $disponible), 2);

            if ($valor <= 0) continue; // préstamo ya pagado

            $usadoAhora[$documento] = ($usadoAhora[$documento] ?? 0) + $valor;
        
            $partes = explode('%', $documento);
            $numero = $partes[1] ?? null;

            $detalle = new NomPeriodoPagoDetalles([
                'id_concepto' => $novedad->id_concepto,
                'tipo_unidad' => $novedad->concepto->unidad,
                'porcentaje' => 0,
                'observacion' => $numero ? 'Doc ref: '.$numero.' - '.$novedad->observacion : $novedad->observacion,
                'unidades' => $novedad->unidades,
                'valor' => $valor * -1,
                'base' => $disponible,
                'documento_referencia' => $documento,
            ]);
            $detalle->setRelation('concepto', $novedad->concepto);

            $detalles[] = $detalle;
        }

        return $detalles;
    }

    // Saldo real según contabilidad
    private static function saldoContable(NomNovedadesGenerales $novedad): float
    {
        [$idCuenta, $referencia] = array_pad(explode('%', $novedad->documento_referencia, 2), 2, null);

        $extracto = (new Extracto(
            id_nit: $novedad->id_empleado,
            documento_referencia: $referencia,
            id_cuenta: $idCuenta
        ))->actual()->first();

        return (float) ($extracto->saldo ?? 0);
    }

    // Cuotas ya calculadas en periodos anteriores que todavía NO se han causado
    private static function comprometidoAntes(NomPeriodoPagos $periodoPago, string $documento): float
    {
        $pendientes = NomPeriodoPagos::query()
            ->select('id')
            ->where('id_empleado', $periodoPago->id_empleado)
            ->where('estado', NomPeriodoPagos::ESTADO_PENDIENTE)
            ->whereDate('fecha_fin_periodo', '<', $periodoPago->fecha_inicio_periodo);

        return (float) NomPeriodoPagoDetalles::whereIn('id_periodo_pago', $pendientes)
            ->where('documento_referencia', $documento)
            ->sum('valor');
    }
}