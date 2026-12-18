<?php

namespace App\Helpers\FacturaElectronica;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use App\Models\Sistema\VariablesEntorno;

/**
 * Llama a los endpoints de habilitación DIAN de Fe2.
 * Usa la conexión 'sam' de la empresa actual para leer end_point_fe y token_key_fe.
 */
class Fe2HabilitacionClient
{
	public function baseUrl(): string
	{
		$url = VariablesEntorno::where('nombre', 'end_point_fe')->value('valor') ?: config('services.fe2.url');

		return rtrim((string) $url, '/');
	}

	/** Token de la empresa sin el prefijo "Bearer ". Vacío = la empresa no está registrada. */
	public function token(): string
	{
		$valor = (string) VariablesEntorno::where('nombre', 'token_key_fe')->value('valor');

		return trim(preg_replace('/^\s*(Bearer(\s+|$))+/i', '', $valor));
	}

	/** Guarda la conexión en el entorno, con el formato que ya usan las demás empresas: "Bearer <token>". */
	public function guardarConexion(string $token): void
	{
		VariablesEntorno::updateOrCreate(['nombre' => 'token_key_fe'], ['valor' => 'Bearer ' . $token]);
		VariablesEntorno::updateOrCreate(['nombre' => 'end_point_fe'], ['valor' => $this->urlRegistro()]);
	}

	/** El registro usa siempre FE2_URL: el token de administrador no se envía a una URL del entorno. */
	public function urlRegistro(): string
	{
		return rtrim((string) config('services.fe2.url'), '/');
	}

	/** Crea la empresa en Fe2 con el token de administrador. */
	public function crearEmpresa(array $datos): Response
	{
		return $this->http(config('services.fe2.admin_token'), $this->urlRegistro())->post('/habilitacion/empresa', $datos);
	}

	public function subirCertificado(string $binario, string $password): Response
	{
		return $this->http()->put('/config/certificate', [
			'certificate' => base64_encode($binario),
			'password' => $password,
		]);
	}

	public function extraerEnlace(string $texto): Response
	{
		return $this->http()->post('/habilitacion/enlace', ['texto' => $texto]);
	}

	/** Fe2 entra al portal de la DIAN y registra el software. Tarda: son varias páginas de la DIAN. */
	public function configurarAutomatica(string $texto): Response
	{
		return $this->http()->timeout(290)->post('/habilitacion/automatica', ['texto' => $texto, 'autorizo' => true]);
	}

	public function configurar(string $softwareId, string $pin, string $testSetId): Response
	{
		return $this->http()->put('/habilitacion', [
			'software_id' => $softwareId,
			'pin' => $pin,
			'test_set_id' => $testSetId,
		]);
	}

	public function estado(): Response
	{
		return $this->http()->get('/habilitacion/estado');
	}

	private function http(?string $token = null, ?string $url = null)
	{
		return Http::baseUrl($url ?? $this->baseUrl())
			->acceptJson()
			->timeout(30)
			->withToken($token ?? $this->token());
	}
}
