<?php

namespace App\Helpers\Pasarelas;

use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Client\ConnectionException;

/**
 * Wompi Colombia con las llaves de cada empresa (App\Helpers\Wompi es solo para cobrar la suscripción).
 * Docs: https://docs.wompi.co/docs/colombia/widget-checkout-web/ y .../eventos/
 */
class WompiPasarela implements Pasarela
{
    use EligeTransaccion;

    private const CHECKOUT = 'https://checkout.wompi.co/p/';
    private const API = ['pruebas' => 'https://sandbox.wompi.co/v1/', 'produccion' => 'https://production.wompi.co/v1/'];
    private const ESTADOS = ['PENDING' => 'pendiente', 'APPROVED' => 'aprobado', 'DECLINED' => 'rechazado', 'VOIDED' => 'anulado', 'ERROR' => 'rechazado'];
    private const LLAVES = [
        'publica' => ['/^pub_(test|prod)_[A-Za-z0-9]{8,100}$/', 'La llave pública'],
        'privada' => ['/^prv_(test|prod)_[A-Za-z0-9]{8,100}$/', 'La llave privada'],
        'integridad' => ['/^(test|prod)_integrity_[A-Za-z0-9]{8,100}$/', 'El secreto de integridad'],
        'eventos' => ['/^(test|prod)_events_[A-Za-z0-9]{8,100}$/', 'El secreto de eventos'],
    ];

    /** $llaves: publica, privada, integridad y eventos (opcional) */
    public function __construct(private string $modo, private array $llaves)
    {
    }

    /** Revisa el formato y que todas sean del mismo ambiente. Devuelve el modo. */
    public static function modoDeLlaves(array $llaves): string
    {
        $ambientes = [];

        foreach (self::LLAVES as $campo => [$formato, $nombre]) {
            $valor = $llaves[$campo] ?? '';
            if ($campo === 'eventos' && !$valor) continue;
            if (!preg_match($formato, $valor, $m)) {
                throw new PasarelaException("{$nombre} no es correcto. Cópialo completo desde Wompi.");
            }
            $ambientes[$m[1]] = true;
        }

        if (count($ambientes) > 1) {
            throw new PasarelaException('Mezclaste llaves de prueba y de producción. Todas deben ser del mismo ambiente.');
        }

        return isset($ambientes['prod']) ? 'produccion' : 'pruebas';
    }

    public function comprobar(): string
    {
        try {
            $comercio = $this->consultar('merchants/' . rawurlencode($this->llaves['publica']), [], false);
            $privada = $this->consultar('transactions', ['reference' => 'comprobacion-de-llaves']);
        } catch (ConnectionException $e) {
            throw new PasarelaException('No pudimos contactar a Wompi. Intenta de nuevo en unos minutos.');
        }

        if (in_array($comercio->status(), [404, 422])) throw new PasarelaException('Wompi no reconoce la llave pública. Revisa que esté completa.');
        if (in_array($privada->status(), [401, 403])) throw new PasarelaException('Wompi no reconoce la llave privada. Revisa que esté completa.');
        if (!$comercio->ok() || !$privada->ok()) throw new PasarelaException('Wompi no respondió bien. Intenta de nuevo en unos minutos.');

        return mb_substr((string) $comercio->json('data.name'), 0, 190);
    }

    /** La dirección va firmada: si alguien cambia el monto, Wompi la rechaza. */
    public function abrir(array $cobro): string
    {
        $centavos = $cobro['valor'] * 100;
        $vence = $cobro['vence']->copy()->utc()->format('Y-m-d\TH:i:s.v\Z');

        return self::CHECKOUT . '?' . http_build_query(array_filter([
            'public-key' => $this->llaves['publica'],
            'currency' => 'COP',
            'amount-in-cents' => $centavos,
            'reference' => $cobro['referencia'],
            'signature:integrity' => hash('sha256', "{$cobro['referencia']}{$centavos}COP{$vence}{$this->llaves['integridad']}"),
            // En local no se envía: Wompi bloquea (403) las direcciones localhost. Allí el pago se confirma con «php artisan pagos:revisar»
            'redirect-url' => str_starts_with($cobro['volver'], 'https://') ? $cobro['volver'] : null,
            'expiration-time' => $vence,
            'customer-data:email' => $cobro['email'] ?? null,
            'customer-data:full-name' => $cobro['nombre'] ?? null,
        ]));
    }

    public function porId(string $id): ?array
    {
        if (!preg_match('/^[\w-]{5,80}$/', $id)) return null;

        $r = $this->consultar("transactions/{$id}");
        if (in_array($r->status(), [401, 403, 404, 422])) return null;

        return $this->aTransaccion($r->throw()->json('data'));
    }

    public function porReferencia(string $referencia): ?array
    {
        $lista = $this->consultar('transactions', ['reference' => $referencia])->throw()->json('data') ?? [];
        $lista = array_filter(array_map(fn ($t) => $this->aTransaccion($t), $lista), fn ($t) => $t && $t['referencia'] === $referencia);

        return $this->laQueManda(array_values($lista));
    }

    /** ¿El aviso lo envió Wompi? Se firma con el secreto de eventos de ESTA empresa. */
    public function eventoValido(array $cuerpo): bool
    {
        $campos = $cuerpo['signature']['properties'] ?? null;
        $firma = $cuerpo['signature']['checksum'] ?? null;

        if (empty($this->llaves['eventos']) || !is_array($campos) || !$campos || count($campos) > 20 || !is_string($firma) || !isset($cuerpo['timestamp'])) {
            return false;
        }

        $texto = '';
        foreach ($campos as $campo) {
            $valor = is_string($campo) ? data_get($cuerpo['data'] ?? [], $campo) : null;
            $texto .= is_bool($valor) ? ($valor ? 'true' : 'false') : (is_scalar($valor) ? $valor : '');
        }

        return hash_equals(hash('sha256', $texto . $cuerpo['timestamp'] . $this->llaves['eventos']), strtolower($firma));
    }

    private function consultar(string $ruta, array $parametros = [], bool $privada = true): Response
    {
        $http = Http::acceptJson()->timeout(10);

        return ($privada ? $http->withToken($this->llaves['privada']) : $http)->get(self::API[$this->modo] . $ruta, $parametros);
    }

    private function aTransaccion($t): ?array
    {
        $estado = self::ESTADOS[$t['status'] ?? ''] ?? null;
        if (!$estado || empty($t['id']) || empty($t['reference'])) return null;

        return [
            'id' => (string) $t['id'],
            'referencia' => (string) $t['reference'],
            'estado' => $estado,
            'centavos' => (int) ($t['amount_in_cents'] ?? 0),
            'moneda' => (string) ($t['currency'] ?? ''),
            'metodo' => mb_substr((string) ($t['payment_method_type'] ?? ''), 0, 40) ?: null,
        ];
    }
}
