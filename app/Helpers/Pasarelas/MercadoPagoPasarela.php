<?php

namespace App\Helpers\Pasarelas;

use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\ConnectionException;

/**
 * Mercado Pago Colombia (Checkout Pro). Solo necesita el Access Token de la empresa.
 * Sus avisos no se creen: se toma el id y el pago se consulta con el token, por eso no se pide la clave de los webhooks.
 * Docs: https://www.mercadopago.com.co/developers/es/docs/checkout-pro-preferences/overview
 */
class MercadoPagoPasarela implements Pasarela
{
    use EligeTransaccion;

    private const ESTADOS = [
        'pending' => 'pendiente',
        'in_process' => 'pendiente',
        'authorized' => 'pendiente',
        'approved' => 'aprobado',
        'in_mediation' => 'aprobado', // hay un reclamo abierto: el dinero sigue cobrado hasta que se resuelva
        'rejected' => 'rechazado',
        'cancelled' => 'rechazado',   // venció sin pagarse (p. ej. efectivo)
        'refunded' => 'anulado',
        'charged_back' => 'anulado',
    ];

    /** $credenciales: token */
    public function __construct(private string $modo, private array $credenciales)
    {
    }

    public function comprobar(): string
    {
        $token = $this->credenciales['token'];

        if (preg_match('/^(APP_USR|TEST)-[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $token)) {
            throw new PasarelaException('Esa es la Public Key. Copia el Access Token, que es más largo.');
        }
        if (!preg_match('/^(APP_USR|TEST)-[\w-]{20,250}$/', $token)) {
            throw new PasarelaException('El Access Token no es correcto. Cópialo completo: empieza por APP_USR.');
        }

        try {
            $r = $this->http()->get('users/me');
        } catch (ConnectionException $e) {
            throw new PasarelaException('No pudimos contactar a Mercado Pago. Intenta de nuevo en unos minutos.');
        }

        if (in_array($r->status(), [401, 403])) throw new PasarelaException('Mercado Pago no reconoce ese Access Token. Revisa que esté completo.');
        if (!$r->ok() || !$r->json('id')) throw new PasarelaException('Mercado Pago no respondió bien. Intenta de nuevo en unos minutos.');
        if ($r->json('site_id', 'MCO') !== 'MCO') throw new PasarelaException('Esa cuenta de Mercado Pago no es de Colombia.');

        // Los tokens de prueba y los reales empiezan igual: la cuenta es la que dice si es de prueba
        $prueba = str_starts_with($token, 'TEST-') || in_array('test_user', (array) $r->json('tags'));
        if ($prueba && $this->modo === 'produccion') {
            throw new PasarelaException('Ese Access Token es de prueba. Elige «Prueba» o copia el de producción.');
        }

        return mb_substr((string) ($r->json('nickname') ?? $r->json('email')), 0, 190);
    }

    public function abrir(array $cobro): string
    {
        $https = fn ($url) => str_starts_with((string) $url, 'https://') ? $url : null; // en local Mercado Pago no acepta http
        $volver = $https($cobro['volver']);

        $r = $this->http()->post('checkout/preferences', array_filter([
            'items' => [['id' => '1', 'title' => mb_substr($cobro['titulo'], 0, 250), 'quantity' => 1, 'unit_price' => $cobro['valor'], 'currency_id' => 'COP']],
            'payer' => array_filter(['name' => $cobro['nombre'] ?? null, 'email' => $cobro['email'] ?? null]),
            'external_reference' => $cobro['referencia'],
            'expires' => true,
            'expiration_date_to' => $cobro['vence']->format('Y-m-d\TH:i:s.vP'),
            'notification_url' => $https($cobro['avisos']),
            'back_urls' => $volver ? ['success' => $volver, 'pending' => $volver, 'failure' => $volver] : null,
            'auto_return' => $volver ? 'approved' : null,
        ]));

        $url = $r->json('init_point'); // también en pruebas: Mercado Pago pide no usar sandbox_init_point
        if (!$r->successful() || !$https($url)) {
            throw new \RuntimeException("Mercado Pago respondió {$r->status()} al crear el cobro: " . mb_substr((string) $r->json('message'), 0, 200));
        }

        return $url;
    }

    public function porId(string $id): ?array
    {
        if (!preg_match('/^\d{5,25}$/', $id)) return null;

        $r = $this->http()->get("v1/payments/{$id}");
        if (in_array($r->status(), [400, 403, 404])) return null;

        return $this->aTransaccion($r->throw()->json());
    }

    public function porReferencia(string $referencia): ?array
    {
        $lista = $this->http()->get('v1/payments/search', [
            'sort' => 'date_created', 'criteria' => 'desc', 'external_reference' => $referencia,
        ])->throw()->json('results') ?? [];
        $lista = array_filter(array_map(fn ($t) => $this->aTransaccion($t), $lista), fn ($t) => $t && $t['referencia'] === $referencia);

        return $this->laQueManda(array_values($lista));
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl('https://api.mercadopago.com/')->acceptJson()->timeout(12)->withToken($this->credenciales['token']);
    }

    private function aTransaccion($p): ?array
    {
        $estado = self::ESTADOS[$p['status'] ?? ''] ?? null;
        if (!$estado || empty($p['id']) || empty($p['external_reference'])) return null;
        if (($p['live_mode'] ?? true) === false && $this->modo === 'produccion') return null; // un pago de prueba nunca cuenta en producción

        return [
            'id' => (string) $p['id'],
            'referencia' => (string) $p['external_reference'],
            'estado' => $estado,
            'centavos' => (int) round((float) ($p['transaction_amount'] ?? 0) * 100),
            'moneda' => (string) ($p['currency_id'] ?? ''),
            'metodo' => mb_substr((string) ($p['payment_type_id'] ?? ''), 0, 40) ?: null,
        ];
    }
}
