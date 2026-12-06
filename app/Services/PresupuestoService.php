<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use App\Models\Sistema\PlanCuentas;
use App\Models\Sistema\Presupuesto;
use App\Models\Sistema\PresupuestoDetalle;

class PresupuestoService
{
    public const MESES = [
        'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
        'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre',
    ];

    public const CAMPOS = ['presupuesto', ...self::MESES];

    /**
     * auxiliar:
     *   0 = cuenta padre (agrupadora)
     *   1 = cuenta auxiliar (hoja)
     *   2 = fila de totales
     */
    public function generar(Presupuesto $presupuesto): void
    {
        $prefijo = $presupuesto->tipo == 1 ? '4' : '5';

        $hojas = PlanCuentas::where('cuenta', 'LIKE', $prefijo . '%')
            ->where('auxiliar', 1)
            ->with('padre')
            ->get();

        $filas = [];

        foreach ($hojas as $hoja) {
            $filas[$hoja->cuenta] = $this->fila($presupuesto->id, $hoja);

            if ($hoja->padre) {
                $filas[$hoja->padre->cuenta] ??= $this->fila($presupuesto->id, $hoja->padre);
            }
        }

        ksort($filas, SORT_STRING);

        $total = $this->fila($presupuesto->id, null);

        // Totales arriba y abajo (dos filas distintas con los mismos valores)
        $filas = [$total, ...array_values($filas), $total];

        foreach (array_chunk($filas, 200) as $chunk) {
            PresupuestoDetalle::insert($chunk);
        }

        $this->recalcular($presupuesto->id);
    }

    /**
     * Reparte un valor anual en 12 meses sin perder centavos.
     * El residuo va a diciembre.
     */
    public function repartir(float $valor): array
    {
        $mes   = round($valor / 12, 2);
        $meses = array_fill(0, 12, $mes);
        $meses[11] = round($valor - $mes * 11, 2);

        return array_combine(self::MESES, $meses);
    }

    /**
     * Regla única de qué fila es editable.
     * - Hoja sin agrupar      => editable
     * - Padre agrupado        => editable
     * - Cualquier otra        => NO editable
     */
    public static function esEditable(PresupuestoDetalle $d): bool
    {
        return match ((int) $d->auxiliar) {
            1       => !$d->es_grupo,
            0       => (bool) $d->es_grupo,
            default => false,
        };
    }

    /**
     * Actualiza una celda concreta y recalcula todo el presupuesto.
     */
    public function actualizarCelda(
        PresupuestoDetalle $detalle,
        string $campo,
        float $valor,
        bool $repartir
    ): void {
        $detalle->{$campo} = $valor;

        if ($campo === 'presupuesto' && $repartir) {
            foreach ($this->repartir($valor) as $mes => $v) {
                $detalle->{$mes} = $v;
            }
        }

        $detalle->diferencia = round($detalle->presupuesto - $this->sumaMeses($detalle), 2);
        $detalle->updated_by = request()->user()->id;
        $detalle->save();

        $this->recalcular($detalle->id_presupuesto);
    }

    /**
     * Copia enero a los 12 meses. El Ppto general pasa a ser 12 × enero.
     */
    public function copiarEnero(PresupuestoDetalle $detalle): void
    {
        $valor = (float) $detalle->enero;

        foreach (self::MESES as $mes) {
            $detalle->{$mes} = $valor;
        }

        $detalle->presupuesto = round($valor * 12, 2);
        $detalle->diferencia  = 0;
        $detalle->updated_by  = request()->user()->id;
        $detalle->save();

        $this->recalcular($detalle->id_presupuesto);
    }

    /**
     * Aplica muchas celdas de una vez:
     * [['id' => 1, 'campo' => 'enero', 'valor' => 100], ...]
     * Recalcula UNA sola vez por presupuesto al final.
     */
    public function actualizarLote(array $celdas, bool $repartir = false): array
    {
        $porId    = collect($celdas)->groupBy('id');
        $detalles = PresupuestoDetalle::whereIn('id', $porId->keys()->all())
            ->get()
            ->keyBy('id');

        $actualizadas = 0;
        $omitidas     = 0;

        DB::connection('sam')->transaction(function () use (
            $porId, $detalles, $repartir, &$actualizadas, &$omitidas
        ) {
            $presupuestos = [];

            foreach ($porId as $id => $items) {
                $detalle = $detalles->get($id);

                if (!$detalle || !self::esEditable($detalle)) {
                    $omitidas += $items->count();
                    continue;
                }

                foreach ($items as $c) {
                    $detalle->{$c['campo']} = (float) $c['valor'];

                    if ($c['campo'] === 'presupuesto' && $repartir) {
                        foreach ($this->repartir((float) $c['valor']) as $mes => $v) {
                            $detalle->{$mes} = $v;
                        }
                    }
                    $actualizadas++;
                }

                $detalle->diferencia = round($detalle->presupuesto - $this->sumaMeses($detalle), 2);
                $detalle->updated_by = request()->user()->id;
                $detalle->save();

                $presupuestos[$detalle->id_presupuesto] = true;
            }

            foreach (array_keys($presupuestos) as $idPresupuesto) {
                $this->recalcular($idPresupuesto);
            }
        });

        return ['actualizadas' => $actualizadas, 'omitidas' => $omitidas];
    }

    /**
     * Agrupa / desagrupa una cuenta padre.
     */
    public function cambiarGrupo(PresupuestoDetalle $padre, bool $activar): void
    {
        $hijas = PresupuestoDetalle::where('id_presupuesto', $padre->id_presupuesto)
            ->where('auxiliar', 1)
            ->where('cuenta', 'LIKE', $padre->cuenta . '%');

        // Al agrupar, el padre arranca con la suma de sus hijas.
        if ($activar) {
            foreach (self::CAMPOS as $c) {
                $padre->{$c} = (clone $hijas)->sum($c);
            }
        }

        $padre->es_grupo   = $activar;
        $padre->diferencia = round($padre->presupuesto - $this->sumaMeses($padre), 2);
        $padre->updated_by = request()->user()->id;
        $padre->save();

        (clone $hijas)->update([
            'es_grupo'   => $activar,
            'updated_by' => request()->user()->id,
        ]);

        $this->recalcular($padre->id_presupuesto);
    }

    /**
     * Recalcula padres no agrupados y totales en una sola pasada.
     */
    public function recalcular(int $idPresupuesto): void
    {
        DB::connection('sam')->transaction(function () use ($idPresupuesto) {
            $filas  = PresupuestoDetalle::where('id_presupuesto', $idPresupuesto)->get();
            $hojas  = $filas->where('auxiliar', 1);
            $padres = $filas->where('auxiliar', 0);

            foreach ($padres as $padre) {
                if ($padre->es_grupo) {
                    // Agrupado: manda el valor propio del padre.
                    $padre->diferencia = round($padre->presupuesto - $this->sumaMeses($padre), 2);
                } else {
                    // No agrupado: suma de sus hojas.
                    $hijas = $hojas->filter(
                        fn ($h) => str_starts_with((string) $h->cuenta, (string) $padre->cuenta)
                    );

                    foreach ([...self::CAMPOS, 'diferencia'] as $c) {
                        $padre->{$c} = round($hijas->sum($c), 2);
                    }
                }

                $padre->save();
            }

            foreach ($filas->where('auxiliar', 2) as $total) {
                foreach ([...self::CAMPOS, 'diferencia'] as $c) {
                    $total->{$c} = round($padres->sum($c), 2);
                }
                $total->save();
            }
        });
    }

    private function sumaMeses(PresupuestoDetalle $d): float
    {
        return array_sum(array_map(fn ($m) => (float) $d->{$m}, self::MESES));
    }

    private function fila(int $idPresupuesto, ?PlanCuentas $cuenta): array
    {
        $base = array_fill_keys([...self::CAMPOS, 'diferencia'], 0);

        return $base + [
            'id_presupuesto' => $idPresupuesto,
            'id_padre'       => $cuenta && $cuenta->auxiliar ? $cuenta->id_padre : null,
            'es_grupo'       => false,
            'cuenta'         => $cuenta->cuenta ?? '',
            'nombre'         => $cuenta->nombre ?? 'TOTALES',
            'auxiliar'       => $cuenta ? $cuenta->auxiliar : 2,
            'created_by'     => request()->user()->id,
            'updated_by'     => request()->user()->id,
        ];
    }
}