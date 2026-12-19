<?php

namespace App\Services\OpenAI;

use OpenAI;
use GuzzleHttp\Client;
use OpenAI\Exceptions\RateLimitException;

class OpenAIService
{
    protected $client;

    public function __construct()
    {
        $this->client = OpenAI::factory()
            ->withApiKey(config('services.openai.key'))
            ->withHttpClient(new Client([
                'connect_timeout' => 30,
                'timeout'         => 180,
                'read_timeout'    => 180,
            ]))
            ->make();
    }

    /**
     * Ejecuta una petición a OpenAI con reintentos y fallback de modelo.
     */
    public function chat(array $params)
    {
        $maxIntentos  = 4;
        $intento      = 0;
        $modeloActual = $params['model'] ?? 'gpt-4o';

        while (true) {
            try {
                $params['model'] = $modeloActual;

                $inicio = microtime(true);
                $response = $this->client->responses()->create($params);
                $duracion = round(microtime(true) - $inicio, 2);

                \Log::info('OpenAI OK', [
                    'modelo'   => $modeloActual,
                    'intento'  => $intento + 1,
                    'segundos' => $duracion,
                ]);

                return $response;

            } catch (RateLimitException $e) {
                $intento++;

                if ($intento >= $maxIntentos) {
                    // Último intento fallido. Si estamos en gpt-4o, caer a gpt-4o-mini
                    if ($modeloActual === 'gpt-4o') {
                        \Log::warning('OpenAI: cayendo a gpt-4o-mini tras rate limit.');
                        $modeloActual = 'gpt-4o-mini';
                        $intento = 0;
                        continue;
                    }

                    \Log::error('OpenAI: rate limit definitivo.', [
                        'error' => $e->getMessage(),
                    ]);
                    throw $e;
                }

                $espera = $this->calcularEspera($e, $intento);

                \Log::warning('OpenAI rate limit. Reintentando.', [
                    'intento'  => $intento,
                    'modelo'   => $modeloActual,
                    'espera'   => $espera,
                ]);

                sleep($espera);
            }
        }
    }

    /**
     * Calcula cuántos segundos esperar antes de reintentar.
     * Prioriza el header Retry-After; si no existe, backoff exponencial + jitter.
     */
    protected function calcularEspera(RateLimitException $e, int $intento): int
    {
        // Intentar leer Retry-After del response
        try {
            $retryAfter = (int) $e->getResponse()->getHeaderLine('Retry-After');
            if ($retryAfter > 0) {
                return min($retryAfter, 60); // máximo 60s
            }
        } catch (\Throwable $t) {
            // ignorar
        }

        // Backoff exponencial: 2, 4, 8, 16 segundos
        $base = pow(2, $intento);

        // Jitter: aleatorio entre 0 y 1.5s para evitar colisiones
        $jitter = random_int(0, 1500) / 1000;

        return (int) min($base + $jitter, 30);
    }
}   