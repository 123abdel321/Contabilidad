<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use App\Models\Portafolio\PlanCuentas;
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

        $filas = [$total, ...array_values($filas), $total];

        foreach (array_chunk($filas, 200) as $chunk) {
            PresupuestoDetalle::insert($chunk);
        }

        $this->recalcular($presupuesto->id);
    }

    public function repartir(float $valor): array
    {
        $mes   = round($valor / 12, 2);
        $meses = array_fill(0, 12, $mes);
        $meses[11] = round($valor - $mes * 11, 2);

        return array_combine(self::MESES, $meses);
    }

    public static function esEditable(PresupuestoDetalle $d): bool
    {
        return match ((int) $d->auxiliar) {
            1       => !$d->es_grupo,
            0       => (bool) $d->es_grupo,
            default => false,
        };
    }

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

    public function cambiarGrupo(PresupuestoDetalle $padre, bool $activar): void
    {
        $hijas = PresupuestoDetalle::where('id_presupuesto', $padre->id_presupuesto)
            ->where('auxiliar', 1)
            ->where('cuenta', 'LIKE', $padre->cuenta . '%');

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

    public function recalcular(int $idPresupuesto): void
    {
        DB::connection('sam')->transaction(function () use ($idPresupuesto) {
            $filas  = PresupuestoDetalle::where('id_presupuesto', $idPresupuesto)->get();
            $hojas  = $filas->where('auxiliar', 1);
            $padres = $filas->where('auxiliar', 0);

            foreach ($padres as $padre) {
                if ($padre->es_grupo) {
                    $padre->diferencia = round($padre->presupuesto - $this->sumaMeses($padre), 2);
                } else {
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

    /**
     * Sincroniza una cuenta creada o editada con TODOS los presupuestos.
     */
    public function syncAccountWithBudgets(
        int $idCuenta,
        int $userId,
        ?string $oldCuenta = null,
        ?int $oldPadreId = null
    ): void {
        DB::connection('sam')->transaction(function () use ($idCuenta, $userId, $oldCuenta, $oldPadreId) {
            $cuenta = PlanCuentas::with('padre')->findOrFail($idCuenta);
            $tipo   = $this->tipoPorCuenta((string) $cuenta->cuenta);
            $codigoAnterior = $oldCuenta ?? $cuenta->cuenta;

            foreach (Presupuesto::all() as $p) {
                $detalle = PresupuestoDetalle::where('id_presupuesto', $p->id)
                    ->where('cuenta', $codigoAnterior)
                    ->whereIn('auxiliar', [0, 1])
                    ->first();

                // La cuenta ya no pertenece a este tipo de presupuesto
                if ($tipo === null || (int) $p->tipo !== $tipo) {
                    $detalle?->delete();
                    $this->recalcular($p->id);
                    continue;
                }

                $filaPadre = $cuenta->padre
                    ? $this->normalizarPadre($cuenta->padre, $p->id, $userId)
                    : null;

                if ($oldPadreId && $oldPadreId !== (int) $cuenta->id_padre) {
                    if ($viejo = PlanCuentas::find($oldPadreId)) {
                        $this->normalizarPadre($viejo, $p->id, $userId);
                    }
                }

                $esPadre = (int) $cuenta->auxiliar === 0;

                if ($detalle) {
                    if ((int) $detalle->auxiliar === 1 && $esPadre) {
                        $detalle->fill($this->ceros());
                        $detalle->es_grupo = false;
                    }

                    $detalle->fill([
                        'cuenta'     => $cuenta->cuenta,
                        'nombre'     => $cuenta->nombre,
                        'auxiliar'   => $cuenta->auxiliar,
                        'id_padre'   => $esPadre ? null : $cuenta->id_padre,
                        'updated_by' => $userId,
                    ])->save();
                } else {
                    $fila = $this->fila($p->id, $cuenta, $userId);
                    $fila['es_grupo'] = !$esPadre && (bool) ($filaPadre->es_grupo ?? false);

                    PresupuestoDetalle::insert([$fila]);
                }

                $this->recalcular($p->id);
            }
        });
    }

    /**
     * Sincroniza la eliminación de una cuenta (llamar DESPUÉS de borrarla del plan).
     */
    public function syncDeletedAccount(string $codigo, ?int $idPadre, ?int $userId = null): void
    {
        $userId ??= request()->user()->id;

        DB::connection('sam')->transaction(function () use ($codigo, $idPadre, $userId) {
            $padre = $idPadre ? PlanCuentas::find($idPadre) : null;

            foreach (Presupuesto::all() as $p) {
                PresupuestoDetalle::where('id_presupuesto', $p->id)
                    ->where('cuenta', $codigo)
                    ->where('auxiliar', 1)
                    ->delete();

                if ($padre) {
                    $this->normalizarPadre($padre, $p->id, $userId);
                }

                $this->recalcular($p->id);
            }
        });
    }

    /**
     * Deja la fila del padre coherente con sus hijos reales en plan_cuentas.
     */
    private function normalizarPadre(PlanCuentas $padre, int $idPresupuesto, int $userId): ?PresupuestoDetalle
    {
        $tipoPresupuesto = Presupuesto::find($idPresupuesto)?->tipo;

        if ($this->tipoPorCuenta((string) $padre->cuenta) !== (int) $tipoPresupuesto) {
            return null;
        }

        $tieneHijos = PlanCuentas::where('id_padre', $padre->id)->exists();

        $fila = PresupuestoDetalle::where('id_presupuesto', $idPresupuesto)
            ->where('cuenta', $padre->cuenta)
            ->whereIn('auxiliar', [0, 1])
            ->first();

        if ($tieneHijos) {
            if (!$fila) {
                $nueva = $this->fila($idPresupuesto, $padre, $userId);
                $nueva['auxiliar'] = 0;
                $nueva['id_padre'] = null;
                PresupuestoDetalle::insert([$nueva]);

                return PresupuestoDetalle::where('id_presupuesto', $idPresupuesto)
                    ->where('cuenta', $padre->cuenta)->first();
            }

            if ((int) $fila->auxiliar === 1) {
                $fila->fill($this->ceros());
                $fila->fill(['auxiliar' => 0, 'id_padre' => null, 'es_grupo' => false, 'updated_by' => $userId])->save();
            }

            return $fila;
        }

        // Sin hijos: el padre vuelve a ser hoja, en cero
        if ($fila && (int) $fila->auxiliar === 0) {
            $fila->fill($this->ceros());
            $fila->fill([
                'auxiliar'   => 1,
                'id_padre'   => $padre->id_padre,
                'es_grupo'   => false,
                'updated_by' => $userId,
            ])->save();
        }

        return $fila;
    }

    private function tipoPorCuenta(string $cuenta): ?int
    {
        return match (substr($cuenta, 0, 1)) {
            '4'     => 1,
            '5'     => 2,
            default => null,
        };
    }

    private function ceros(): array
    {
        return array_fill_keys([...self::CAMPOS, 'diferencia'], 0);
    }

    private function sumaMeses(PresupuestoDetalle $d): float
    {
        return array_sum(array_map(fn ($m) => (float) $d->{$m}, self::MESES));
    }

    private function fila(int $idPresupuesto, ?PlanCuentas $cuenta, ?int $userId = null): array
    {
        $userId ??= request()->user()->id;
        $base    = $this->ceros();

        return $base + [
            'id_presupuesto' => $idPresupuesto,
            'id_padre'       => $cuenta && $cuenta->auxiliar ? $cuenta->id_padre : null,
            'es_grupo'       => false,
            'cuenta'         => $cuenta->cuenta ?? '',
            'nombre'         => $cuenta->nombre ?? 'TOTALES',
            'auxiliar'       => $cuenta ? $cuenta->auxiliar : 2,
            'created_by'     => $userId,
            'updated_by'     => $userId,
        ];
    }
}