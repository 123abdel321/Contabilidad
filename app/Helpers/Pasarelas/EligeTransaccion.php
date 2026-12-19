<?php

namespace App\Helpers\Pasarelas;

trait EligeTransaccion
{
    /** La aprobada; si no, la anulada, la que sigue en curso o la última. */
    private function laQueManda(array $transacciones): ?array
    {
        foreach (['aprobado', 'anulado', 'pendiente'] as $estado) {
            foreach ($transacciones as $t) {
                if ($t['estado'] === $estado) return $t;
            }
        }

        return $transacciones[0] ?? null;
    }
}
