<?php

namespace App\Http\Services;

use DB;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use App\Helpers\Wompi;
use App\Helpers\Pasarelas\WompiPasarela;
use App\Helpers\Pasarelas\PasarelaException;
use App\Jobs\ProcessProvisionedDatabase;
// MODELS
use App\Models\User;
use App\Models\Empresas\Empresa;
use App\Models\Empresas\PagosSuscripcion;
use App\Models\Empresas\SuscripcionPagoLink;
use App\Models\Empresas\ComponentesSuscripcion;

/**
 * Única puerta para cobrar la suscripción: la usan el panel, el registro, el enlace público y el aviso de Wompi.
 * Nada de lo que manda el navegador se da por cierto: el precio sale del catálogo y el pago se consulta en Wompi.
 */
class PagoSuscripcionService
{
    // pagos_suscripciones.estado
    private const RECHAZADO = 0;
    private const APROBADO = 1;
    private const PENDIENTE = 2;

    /** Módulos elegidos con el precio del catálogo. $pedidos: [['id' => 1], ...] */
    public function modulos(array $pedidos): array
    {
        $ids = array_values(array_unique(array_map(fn ($c) => (int) $c['id'], $pedidos)));
        $catalogo = ComponentesSuscripcion::whereIn('id', $ids)->get()->keyBy('id');

        return array_map(function ($id) use ($catalogo) {
            $c = $catalogo->get($id);
            if (!$c) throw new PasarelaException('Uno de los módulos elegidos ya no está disponible. Recarga la página.');
            // Los de tipo 1 solo agrupan rangos: se compra el rango
            if ((int) $c->tipo === 1) throw new PasarelaException("Elige un rango de {$c->nombre}.");

            return ['id_componente' => $c->id, 'nombre' => $c->nombre, 'precio' => (float) $c->precio, 'cantidad' => 1, 'descuento' => 0, 'es_nuevo' => true];
        }, $ids);
    }

    /** Firma para abrir Wompi: solo de un pago sin aprobar y por su valor exacto. */
    public function firmar(string $referencia, int $centavos): string
    {
        $secreto = config('services.wompi.integrity_secret');
        if (!$secreto) throw new PasarelaException('Integrity secret no configurado en el .env');

        $pago = PagosSuscripcion::where('token_db', $referencia)->where('estado', '!=', self::APROBADO)->first();
        if (!$pago || $this->centavos($pago) !== $centavos) {
            throw new PasarelaException('El valor no corresponde a este pago. Recarga la página e intenta de nuevo.');
        }

        return hash('sha256', "{$referencia}{$centavos}COP{$secreto}");
    }

    public function porReferencia(string $referencia): ?PagosSuscripcion
    {
        $pago = PagosSuscripcion::where('token_db', $referencia)->first();
        if ($pago || !preg_match('/^(?:SUSC|PUB)_(\d+)_\d+_\d+$/', $referencia, $m)) return $pago;

        // Al aprobarse, token_db pasa a ser el id de la transacción; la referencia queda en el detalle
        return PagosSuscripcion::where('id_empresa', $m[1])->orderByDesc('id')->get()
            ->first(fn ($p) => $this->referencia($p) === $referencia);
    }

    /**
     * Consulta el pago en Wompi y, si está aprobado, aplica la suscripción una sola vez.
     * Devuelve ['estado' => 0|1|2, 'wompi_status' => string].
     */
    public function confirmar(PagosSuscripcion $pago, ?string $transaccionId = null): array
    {
        $referencia = $this->referencia($pago);
        $wompi = $this->pasarela();
        $t = $transaccionId ? $wompi->porId($transaccionId) : $wompi->porReferencia($referencia);

        if (!$t) throw new PasarelaException('Wompi todavía no reporta este pago. Si ya pagaste, espera unos minutos.');

        if ($t['referencia'] !== $referencia || $t['centavos'] !== $this->centavos($pago) || $t['moneda'] !== 'COP') {
            Log::warning('[Suscripción] La transacción no corresponde al pago', ['pago' => $pago->id, 'transaccion' => $t]);
            throw new PasarelaException('La transacción no corresponde a este pago.');
        }

        $wompiStatus = ['aprobado' => 'APPROVED', 'pendiente' => 'PENDING', 'anulado' => 'VOIDED'][$t['estado']] ?? 'DECLINED';
        $provisionar = null;

        [$pago, $nuevo] = DB::connection('clientes')->transaction(function () use ($pago, $t, $wompiStatus, &$provisionar) {
            // El aviso y el navegador llegan casi a la vez: el segundo espera y ve el pago ya aprobado
            $pago = PagosSuscripcion::lockForUpdate()->findOrFail($pago->id);

            if ((int) $pago->estado === self::APROBADO) {
                // Un intento rechazado con la misma referencia no tumba el aprobado; solo su anulación
                if ($t['estado'] !== 'anulado' || $pago->token_db !== $t['id']) return [$pago, false];
                Log::warning('[Suscripción] Pago anulado después de aplicado: las fechas no se devuelven solas', ['pago' => $pago->id]);
            }

            $detalle = json_decode($pago->detalle_json, true) ?: [];
            $detalle['wompi_transaction_id'] = $t['id'];
            $detalle['wompi_status'] = $wompiStatus;
            $detalle['metodo_pago'] = $t['metodo'] ?? ($detalle['metodo_pago'] ?? 'Tarjeta');
            $detalle['confirmado_at'] = Carbon::now()->toDateTimeString();

            $aprobado = $t['estado'] === 'aprobado';
            $pago->estado = $aprobado ? self::APROBADO : ($t['estado'] === 'pendiente' ? self::PENDIENTE : self::RECHAZADO);
            $pago->detalle_json = json_encode($detalle);
            if ($aprobado) $pago->token_db = $t['id'];
            $pago->save();

            if ($aprobado) $provisionar = $this->aplicar($pago, $detalle);

            return [$pago, $aprobado];
        });

        if ($nuevo) $this->despuesDeAprobar($pago, $provisionar);

        return ['estado' => (int) $pago->estado, 'wompi_status' => (int) $pago->estado === self::APROBADO ? 'APPROVED' : $wompiStatus];
    }

    public function avisoValido(array $cuerpo): bool
    {
        return $this->pasarela()->eventoValido($cuerpo);
    }

    /** Avanza la suscripción. Devuelve la empresa si falta crearle la base de datos. */
    private function aplicar(PagosSuscripcion $pago, array $detalle): ?Empresa
    {
        app(SuscripcionService::class)->aplicarPagoASuscripcion($pago, $detalle);

        $empresa = Empresa::findOrFail($pago->id_empresa);
        if ((int) $empresa->estado !== 5) return null;

        if ($dueno = User::find($empresa->id_usuario_owner)) {
            $dueno->id_empresa = $empresa->id;
            $dueno->has_empresa = $empresa->token_db;
            $dueno->save();
        }

        return $empresa;
    }

    /** Lo que no puede deshacer el pago: cada paso falla por su cuenta y queda en el log. */
    private function despuesDeAprobar(PagosSuscripcion $pago, ?Empresa $provisionar): void
    {
        $pasos = [
            'crear la base de datos' => fn () => $provisionar && ProcessProvisionedDatabase::dispatch(
                $provisionar->id,
                'empresas_generales',
                User::find($provisionar->id_usuario_owner)->remember_token ?? null
            ),
            'marcar el enlace' => function () use ($pago) {
                $token = json_decode($pago->detalle_json, true)['token_link'] ?? null;
                if ($token) SuscripcionPagoLink::where('token', $token)->first()?->marcarComoUsado();
            },
            'generar la venta' => fn () => app(VentaSuscripcionService::class)->generarVentaDesdePago($pago),
        ];

        foreach ($pasos as $paso => $hacer) {
            try {
                $hacer();
            } catch (\Throwable $e) {
                Log::error("[Suscripción] Pago aprobado, pero falló al {$paso}", ['pago' => $pago->id, 'error' => $e->getMessage()]);
            }
        }
    }

    private function referencia(PagosSuscripcion $pago): string
    {
        return (string) ((json_decode($pago->detalle_json, true) ?: [])['reference'] ?? $pago->token_db);
    }

    private function centavos(PagosSuscripcion $pago): int
    {
        return (int) round($pago->valor * 100);
    }

    private function pasarela(): WompiPasarela
    {
        return new WompiPasarela(Wompi::modo(), [
            'publica' => config('services.wompi.public_key'),
            'privada' => config('services.wompi.private_key'),
            'integridad' => config('services.wompi.integrity_secret'),
            'eventos' => config('services.wompi.events_secret'),
        ]);
    }
}
