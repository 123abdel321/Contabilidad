<?php

namespace App\Helpers\Pasarelas;

/**
 * Lo común a todas las pasarelas. Una transacción siempre tiene esta forma:
 * ['id', 'referencia', 'estado' => pendiente|aprobado|rechazado|anulado, 'centavos', 'moneda', 'metodo']
 */
interface Pasarela
{
    /** Pregunta a la pasarela si las credenciales sirven. Devuelve el nombre del comercio o lanza PasarelaException. */
    public function comprobar(): string;

    /**
     * Abre un cobro y devuelve la dirección del checkout.
     * $cobro: referencia, titulo, valor (pesos enteros), vence (Carbon), volver, avisos, nombre, email
     */
    public function abrir(array $cobro): string;

    /** null si no existe o no es de esta cuenta. Lanza si la pasarela no responde. */
    public function porId(string $id): ?array;

    /** El pago que manda para una referencia: puede haber varios intentos y cuenta el aprobado. */
    public function porReferencia(string $referencia): ?array;
}
