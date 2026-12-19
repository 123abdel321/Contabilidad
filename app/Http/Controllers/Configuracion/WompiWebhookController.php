<?php

namespace App\Http\Controllers\Configuracion;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
//SERVICES
use App\Http\Services\CobroEnLineaService;
use App\Http\Services\PagoSuscripcionService;
//MODELS
use App\Models\Empresas\CobroEnLinea;

class WompiWebhookController extends Controller
{
    /**
     * POST /api/wompi/webhook
     * Wompi acepta una sola URL de eventos por cuenta, y con la nuestra se cobran dos cosas. La referencia dice cuál:
     *  - SUSC_ o PUB_: suscripción, que genera la venta.
     *  - PERP-{empresa}-: facturas pagadas desde /documentos-generales-pdf, que generan el recibo.
     * El aviso solo dice qué pago revisar: el estado se consulta en Wompi.
     */
    public function handle(Request $request, PagoSuscripcionService $pagos, CobroEnLineaService $cobros)
    {
        $reference = $request->input('data.transaction.reference');
        $cobro     = is_string($reference) && str_starts_with($reference, 'PERP-')
            ? CobroEnLinea::where('referencia', $reference)->where('pasarela', 'wompi')->first()
            : null;

        if (!config('services.wompi.events_secret')) {
            // No se confía en el aviso, pero sirve: el estado se consulta en Wompi con la llave privada
            \Log::warning('[Wompi Webhook] Falta WOMPI_EVENTS_SECRET: no se puede comprobar quién envía el aviso.');
        } elseif (!$pagos->avisoValido($request->all()) && !$cobro?->cuenta()?->cliente()->eventoValido($request->all())) {
            \Log::warning('[Wompi Webhook] Firma inválida', ['reference' => $reference]);
            return response()->json(['success' => false, 'message' => 'Firma inválida'], 401);
        }

        $txId = $request->input('data.transaction.id');

        if (!is_string($reference) || !is_string($txId) || !$reference || !$txId) {
            return response()->json(['success' => false, 'message' => 'Sin datos de transacción'], 422);
        }

        if ($cobro) {
            try {
                $cobros->verificar($cobro);

                return response()->json(['success' => true, 'message' => 'Webhook procesado']);
            } catch (\Throwable $e) {
                \Log::error('[Wompi Webhook] Error: ' . $e->getMessage(), ['cobro' => $cobro->id]);
                return response()->json(['success' => false, 'message' => 'No se pudo procesar el aviso'], 500);
            }
        }

        $pago = $pagos->porReferencia($reference);

        if (!$pago) {
            \Log::warning('[Wompi Webhook] Pago no encontrado para reference ' . $reference);
            return response()->json(['success' => false, 'message' => 'Pago no encontrado'], 404);
        }

        try {
            $pagos->confirmar($pago, $txId);

            return response()->json(['success' => true, 'message' => 'Webhook procesado']);
        } catch (\Throwable $e) {
            // Con un error, Wompi vuelve a enviar el aviso más tarde
            \Log::error('[Wompi Webhook] Error: ' . $e->getMessage(), ['pago' => $pago->id]);
            return response()->json(['success' => false, 'message' => 'No se pudo procesar el aviso'], 500);
        }
    }
}
