<?php

namespace App\Http\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Helpers\Documento;
use App\Http\Controllers\Traits\BegConsecutiveTrait;
//MODELS
use App\Models\Empresas\Empresa;
use App\Models\Empresas\CobroEnLinea;
use App\Models\Empresas\PasarelaEmpresa;
use App\Models\Sistema\Nits;
use App\Models\Sistema\ConRecibos;
use App\Models\Sistema\PlanCuentas;
use App\Models\Sistema\CentroCostos;
use App\Models\Sistema\Comprobantes;
use App\Models\Sistema\FacFormasPago;
use App\Models\Sistema\ConReciboPagos;
use App\Models\Sistema\VariablesEntorno;
use App\Models\Sistema\DocumentosGeneral;
use App\Models\Sistema\ConReciboDetalles;

/**
 * Hace el recibo de un cobro en línea aprobado. Deja las mismas tablas y asientos que RecibosController::create,
 * pero sin usuario en sesión: el pago lo confirma la pasarela.
 */
class ReciboEnLineaService
{
    use BegConsecutiveTrait;

    /** Si no se puede, el cobro queda 'pendiente' con el motivo: el dinero ya entró y no se puede perder el rastro. */
    public function contabilizar(CobroEnLinea $cobro): bool
    {
        $empresa = Empresa::find($cobro->id_empresa);
        if (!$empresa) return false;

        CobroEnLineaService::usarEmpresa($empresa);

        return DB::connection('clientes')->transaction(function () use ($cobro) {
            $c = CobroEnLinea::lockForUpdate()->find($cobro->id);
            if ($c->estado !== 'aprobado' || $c->contable !== 'pendiente') return $c->contable === 'listo';

            $c->contable_intentos++;

            try {
                $c->id_recibo = DB::connection('sam')->transaction(fn () => $this->crearRecibo($c, $c->cuenta()))->id;
                $c->contable = 'listo';
                $c->contable_error = null;
            } catch (\Throwable $e) {
                $c->contable_error = mb_substr($e->getMessage(), 0, 500);
                Log::error('[Cobro en línea] Pago sin contabilizar', ['cobro' => $c->id, 'empresa' => $c->id_empresa, 'error' => $e->getMessage()]);
            }

            $c->save();

            return $c->contable === 'listo';
        });
    }

    private function crearRecibo(CobroEnLinea $cobro, ?PasarelaEmpresa $cuenta): ConRecibos
    {
        // Son dos bases: si una se guardó y la otra no, el recibo ya hecho se reconoce por la referencia
        $existente = ConRecibos::where('request_id', $cobro->referencia)->first();
        if ($existente) return $existente;

        if (!$cuenta) throw new \Exception('La pasarela ya no está conectada en Entorno → Aplicaciones.');

        // Bloquea el comprobante: dos pagos a la vez no pueden tomar el mismo consecutivo
        $comprobante = Comprobantes::where('tipo_comprobante', Comprobantes::TIPO_INGRESOS)->lockForUpdate()->find($cuenta->id_comprobante);
        $formaPago = FacFormasPago::with('cuenta')->find($cuenta->id_forma_pago);
        if (!$comprobante) throw new \Exception('Elige un comprobante de ingresos en Entorno → Aplicaciones.');
        if (!$formaPago || !$formaPago->cuenta) throw new \Exception('Elige una forma de pago en Entorno → Aplicaciones.');

        $fecha = ($cobro->pagado_en ?? Carbon::now())->format('Y-m-d');
        $cierre = VariablesEntorno::where('nombre', 'fecha_ultimo_cierre')->value('valor');
        if ($cierre && Carbon::parse($fecha)->lt(Carbon::parse($cierre))) {
            throw new \Exception("El {$fecha} está en un periodo contable cerrado.");
        }

        [$abonos, $anticipo] = $this->repartir($cobro);
        $cuentaAnticipo = $anticipo > 0 ? PlanCuentas::find($cuenta->id_cuenta_anticipo) : null;
        if ($anticipo > 0 && !$cuentaAnticipo) {
            throw new \Exception('El cliente pagó más de lo que debe hoy. Elige una cuenta de anticipos en Entorno → Aplicaciones.');
        }

        $consecutivo = (int) $this->getNextConsecutive($comprobante, $fecha);
        while ($this->consecutivoUsado($comprobante, $consecutivo, $fecha)) $consecutivo++;

        $usuario = ['created_by' => $cuenta->updated_by, 'updated_by' => $cuenta->updated_by];
        $nit = Nits::findOrFail($cobro->id_nit);
        $centroCostos = CentroCostos::first();
        $concepto = "PAGO EN LINEA {$cuenta->nombre} {$cobro->transaccion_id}";

        $recibo = new ConRecibos([
            'id_nit' => $nit->id,
            'id_comprobante' => $comprobante->id,
            'fecha_manual' => $fecha,
            'consecutivo' => $consecutivo,
            'total_abono' => round(array_sum(array_column($abonos, 'valor')), 2),
            'total_anticipo' => $anticipo,
            'observacion' => $concepto,
            'estado' => 1,
        ] + $usuario);
        $recibo->request_id = $cobro->referencia;
        $recibo->save();

        $documento = new Documento($comprobante->id, $recibo, $fecha, $consecutivo, false);

        $agregar = function (PlanCuentas $cuenta, string $referencia, float $valor, string $concepto, int $naturaleza) use ($documento, $nit, $centroCostos, $usuario) {
            $documento->addRow(new DocumentosGeneral([
                'id_cuenta' => $cuenta->id,
                'id_nit' => $nit->id,
                'id_centro_costos' => $centroCostos?->id,
                'concepto' => $concepto,
                'documento_referencia' => $referencia,
                'debito' => $valor,
                'credito' => $valor,
            ] + $usuario), $naturaleza); // Documento quita lo que la cuenta no exige
        };

        foreach ($abonos as $a) {
            $this->detalle($recibo, $a['cuenta']->id, $a['documento_referencia'], $concepto, [
                'total_abono' => $a['valor'],
                'total_saldo' => $a['saldo'],
                'nuevo_saldo' => round($a['saldo'] - $a['valor'], 2),
            ]);
            $agregar($a['cuenta'], $a['documento_referencia'], $a['valor'], $concepto, PlanCuentas::CREDITO);
        }

        if ($cuentaAnticipo) {
            $this->detalle($recibo, $cuentaAnticipo->id, $cobro->referencia, $concepto, ['total_anticipo' => $anticipo]);
            $agregar($cuentaAnticipo, $cobro->referencia, $anticipo, $concepto, PlanCuentas::CREDITO);
        }

        ConReciboPagos::create(['id_recibo' => $recibo->id, 'id_forma_pago' => $formaPago->id, 'valor' => $cobro->valor, 'saldo' => 0] + $usuario);
        $agregar($formaPago->cuenta, $cobro->referencia, $cobro->valor, "TOTAL PAGO: {$nit->nombre_completo} - {$consecutivo}", PlanCuentas::DEBITO);

        // Documento deja pasar descuadres si el entorno lo permite; aquí nunca
        if ($documento->getTotals()->diferencia > 0) throw new \Exception('El recibo quedó descuadrado.');
        if (!$documento->save()) throw new \Exception('No se pudo guardar el recibo: ' . json_encode($documento->getErrors(), JSON_UNESCAPED_UNICODE));

        $this->updateConsecutivo($comprobante, $consecutivo);

        return $recibo;
    }

    /** Cruza lo pagado con lo que se debe HOY: el saldo pudo cambiar mientras pagaba. Lo que sobra es anticipo. */
    private function repartir(CobroEnLinea $cobro): array
    {
        $pendientes = CobroEnLineaService::pendientes($cobro->id_nit)->keyBy('clave');
        $abonos = [];
        $resta = round($cobro->valor, 2);

        foreach ($cobro->detalle as $d) {
            $saldo = $pendientes[CobroEnLineaService::clave($d['id_cuenta'], $d['documento_referencia'])]['saldo'] ?? 0;
            $valor = round(min($d['valor'], $saldo, $resta), 2);
            if ($valor <= 0) continue;

            $abonos[] = [
                'cuenta' => PlanCuentas::findOrFail($d['id_cuenta']),
                'documento_referencia' => (string) $d['documento_referencia'],
                'saldo' => $saldo,
                'valor' => $valor,
            ];
            $resta = round($resta - $valor, 2);
        }

        return [$abonos, $resta];
    }

    private function detalle(ConRecibos $recibo, int $idCuenta, string $referencia, string $concepto, array $valores): void
    {
        ConReciboDetalles::create($valores + [
            'id_recibo' => $recibo->id,
            'id_cuenta' => $idCuenta,
            'id_nit' => $recibo->id_nit,
            'fecha_manual' => $recibo->fecha_manual,
            'documento_referencia' => $referencia,
            'consecutivo' => $recibo->consecutivo,
            'concepto' => $concepto,
            'total_factura' => 0,
            'total_abono' => 0,
            'total_saldo' => 0,
            'nuevo_saldo' => 0,
            'total_anticipo' => 0,
            'created_by' => $recibo->created_by,
            'updated_by' => $recibo->updated_by,
        ]);
    }
}
