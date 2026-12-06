<?php

namespace App\Exports;

use App\Exports\Support\ReportExport;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Informes\InfCartera;
use App\Models\Informes\InfCarteraDetalle;
use App\Models\Sistema\Nits;
use App\Models\Sistema\PlanCuentas;

/**
 * Export del informe CARTERA (modo normal, NO por edades).
 *
 * Las columnas dependen del nivel de la cartera (igual que el JS):
 *  - nivel 1 o 2: 8 columnas base (Cuenta, Nit, Ubicación, Saldo ant, Total fact, Total abono, Saldo fin, Zona)
 *  - nivel 3: 8 base + Consecutivo, Días, Mora, Comprobante, Concepto (13-14 columnas)
 *
 * Colores traducidos del rowCallback del JS.
 */
class CarteraExport extends ReportExport
{
    protected ?InfCartera $cabeza = null;
    protected int $nivel = 1;

    public function __construct(int $id, int $empresaId)
    {
        parent::__construct($id, $empresaId);
        $this->cabeza = InfCartera::find($id);
        $this->nivel  = (int) ($this->cabeza->nivel ?? 1);
    }

    protected function title(): string
    {
        $tipo = $this->carteraTipoLabel();
        return $tipo ? "CARTERA - {$tipo}" : 'CARTERA';
    }

    /** Detecta CUENTAS POR COBRAR (13*) vs CUENTAS POR PAGAR (22*). */
    protected function carteraTipoLabel(): ?string
    {
        $idCuenta = $this->cabeza->id_cuenta ?? null;
        if (!$idCuenta) return null;

        $pc = PlanCuentas::find($idCuenta);
        if (!$pc) return null;

        $cuenta = (string) ($pc->cuenta ?? '');
        if (str_starts_with($cuenta, '13')) return 'CUENTAS POR COBRAR';
        if (str_starts_with($cuenta, '22')) return 'CUENTAS POR PAGAR';

        return null;
    }

    protected function headerOffset(): int
    {
        return 5;
    }

    protected function columns(): array
    {
        $agrupaPorCuenta = ($this->cabeza->agrupar_cartera ?? null) === 'id_cuenta';

        // Columnas base (siempre)
        $cols = [
            [
                'header' => 'Cuenta / Documento',
                'width'  => 20,
                'value'  => function ($r) use ($agrupaPorCuenta) {
                    if ($agrupaPorCuenta) {
                        return $r->nivel == 1 ? $r->cuenta : $r->numero_documento;
                    }
                    return $r->nivel == 2 ? $r->cuenta : $r->numero_documento;
                },
            ],
            [
                'header' => 'Nit / Nombre',
                'width'  => 35,
                'value'  => function ($r) use ($agrupaPorCuenta) {
                    if ($agrupaPorCuenta) {
                        return $r->nivel == 1 ? $r->nombre_cuenta : $r->nombre_nit;
                    }
                    return $r->nivel == 2 ? $r->nombre_cuenta : $r->nombre_nit;
                },
            ],
            [
                'header' => 'Ubicación',
                'width'  => 20,
                'value'  => function ($r) {
                    $partes = explode('-', (string) $r->apartamento_nit);
                    return $partes[0] ?? '';
                },
            ],
            [
                'header' => 'Documento ref.',
                'width'  => 20,
                'key'    => 'documento_referencia',
            ],
        ];

        // En nivel 3 se muestran columnas extra
        if ($this->nivel === 3) {
            $cols[] = ['header' => 'Fecha',        'width' => 18, 'key' => 'fecha_manual',      'type' => 'date'];
            $cols[] = ['header' => 'Consecutivo',  'width' => 18, 'key' => 'consecutivo'];
            $cols[] = ['header' => 'Días',         'width' => 15, 'key' => 'dias_cumplidos'];
            $cols[] = ['header' => 'Mora',         'width' => 15, 'key' => 'mora',              'type' => 'money'];
        }

        // Saldos (siempre)
        $cols[] = ['header' => 'Saldo anterior', 'width' => 20, 'key' => 'saldo_anterior', 'type' => 'money'];
        $cols[] = ['header' => 'Total factura',  'width' => 20, 'key' => 'total_facturas',  'type' => 'money'];
        $cols[] = ['header' => 'Total abono',    'width' => 20, 'key' => 'total_abono',     'type' => 'money'];
        $cols[] = ['header' => 'Saldo final',    'width' => 20, 'key' => 'saldo',           'type' => 'money'];

        // Extra de nivel 3
        if ($this->nivel === 3) {
            $cols[] = [
                'header' => 'Comprobante',
                'width'  => 30,
                'value'  => function ($r) {
                    if ($r->nivel != 3) return '';
                    return $r->codigo_comprobante
                        ? trim($r->codigo_comprobante . ' - ' . $r->nombre_comprobante)
                        : '';
                },
            ];
            $cols[] = [
                'header' => 'Concepto',
                'width'  => 35,
                'value'  => fn($r) => $r->nivel == 3 ? $r->concepto : '',
            ];
        }

        return $cols;
    }

    protected function baseQuery(): Builder
    {
        return InfCarteraDetalle::where('id_cartera', $this->id)->orderBy('id');
    }

    /**
     * Traduce el rowCallback del JS a claves de styles().
     * Orden EXACTO del JS (importa porque hay returns tempranos).
     */
    protected function rowStyle($row): ?string
    {
        $nivelData  = (int) $row->nivel;
        $naturaleza = (int) $row->naturaleza_cuenta;

        // 1) Alerta por naturaleza y saldo (nivel 2)
        if ($naturaleza == 0 && $nivelData == 2) {
            if ((int) $row->saldo_anterior < 0 || (int) $row->saldo < 0) {
                return 'highlight-error';
            }
        }
        if ($naturaleza == 1 && $nivelData == 2) {
            if ((int) $row->saldo_anterior > 0 || (int) $row->saldo > 0) {
                return 'highlight-error';
            }
        }

        // 2) Nivel 1
        if ($this->nivel == 1) {
            if ($nivelData == 0) return 'nivel-0';
            if ($nivelData == 9) return 'nivel-9-40';
            if (!empty($row->errores)) return 'error-40';
            return null;
        }

        // 3) Nivel 2
        if ($this->nivel == 2) {
            if ($nivelData == 9) return 'nivel-9-60';
            if ($nivelData == 0) return 'nivel-0';

            if ($nivelData == 1) {
                if (!empty($row->errores)) return 'error-55';

                $doc = (string) ($row->numero_documento ?? '');
                if (in_array($doc, ['TOTALES POR COBRAR', 'CUENTAS POR COBRAR'], true)) {
                    return 'cobrar-40';
                }
                if (in_array($doc, ['TOTALES POR PAGAR', 'CUENTAS POR PAGAR'], true)) {
                    return 'pagar-40';
                }
                return 'nivel-1-40';
            }
            return null;
        }

        // 4) Nivel 3
        if ($this->nivel == 3) {
            if ($nivelData == 9) return 'nivel-9-70';
            if ($nivelData == 0) return 'nivel-0';

            if ($nivelData == 1) {
                if (!empty($row->errores)) return 'error-55';

                $doc = (string) ($row->numero_documento ?? '');
                if (in_array($doc, ['TOTALES POR COBRAR', 'CUENTAS POR COBRAR'], true)) {
                    return 'cobrar-40';
                }
                if (in_array($doc, ['TOTALES POR PAGAR', 'CUENTAS POR PAGAR'], true)) {
                    return 'pagar-40';
                }
                return 'nivel-1-15';
            }

            if ($nivelData == 2) return 'nivel-2-20';
            return null;
        }

        return null;
    }

    protected function styles(): array
    {
        return [
            // Nivel 0 (cabecera de cartera)
            'nivel-0'      => ['fill' => '1C4587', 'color' => 'FFFFFF', 'bold' => true],

            // Nivel 9 (totales)
            'nivel-9-40'   => ['fill' => '66BCDC', 'color' => '000000', 'bold' => true],
            'nivel-9-60'   => ['fill' => '4DA9CE', 'color' => '000000', 'bold' => true],
            'nivel-9-70'   => ['fill' => '3E9BC4', 'color' => '000000', 'bold' => true],

            // Nivel 1 (subtotales)
            'nivel-1-40'   => ['fill' => '66BCDC', 'color' => '000000', 'bold' => true],
            'nivel-1-15'   => ['fill' => 'C2E3EF', 'color' => '000000', 'bold' => true],

            // Nivel 2
            'nivel-2-20'   => ['fill' => 'B3DBED', 'color' => '000000', 'bold' => false],

            // Cobrar / Pagar
            'cobrar-40'    => ['fill' => '66D1CA', 'color' => '000000', 'bold' => true],
            'pagar-40'     => ['fill' => '66D17B', 'color' => '000000', 'bold' => true],

            // Errores
            'error-40'     => ['fill' => 'E06666', 'color' => 'FFFFFF', 'bold' => false],
            'error-55'     => ['fill' => 'D14040', 'color' => 'FFFFFF', 'bold' => false],
            'highlight-error' => ['fill' => 'D14040', 'color' => 'FFFFFF', 'bold' => true],
        ];
    }

    /** Filtros: Fecha + Cuenta + Nit (igual que Balance). */
    protected function filters(): array
    {
        if (!$this->cabeza) return [];

        $fecha = sprintf(
            'Fecha: %s al %s',
            $this->cabeza->fecha_desde ?? 'No especificado',
            $this->cabeza->fecha_hasta ?? 'No especificado'
        );

        $cuenta = 'Cuenta: Todas';
        if ($this->cabeza->id_cuenta) {
            $pc = PlanCuentas::find($this->cabeza->id_cuenta);
            if ($pc) {
                $nom = $pc->nombre ?? $pc->nombre_cuenta ?? '';
                $cuenta = 'Cuenta: ' . trim($pc->cuenta . ($nom ? ' - ' . $nom : ''));
            }
        }

        $nit = 'Nit: Todos';
        if ($this->cabeza->id_nit) {
            $n = Nits::find($this->cabeza->id_nit);
            if ($n) {
                $num = $n->numero_documento ?? '';
                $nom = $n->nombre_completo ?? $n->nombre ?? '';
                $nit = 'Nit: ' . trim($num . ($nom ? ' - ' . $nom : ''));
            }
        }

        return ["FILTROS APLICADOS: {$fecha} | {$cuenta} | {$nit}"];
    }
}