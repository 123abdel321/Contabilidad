<?php

namespace App\Helpers\FacturaElectronica;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;
//MODELS
use App\Models\Sistema\VariablesEntorno;
use App\Models\Sistema\PlanCuentasTipo;

abstract class AbstractFESender
{
	protected $factura;
	protected $pagos;
	protected $cliente;
	protected $proveedor;
	protected $detalles;
	protected $softwareProviderId;
	protected $url;

	public function __construct($factura)
	{
		$iva_inlucido = VariablesEntorno::where('nombre', 'iva_incluido')->first();
		$url_fe = VariablesEntorno::where('nombre', 'end_point_fe')->first();
		$iva_inlucido = $iva_inlucido ? $iva_inlucido->valor : false;
		$factura->loadMissing($this->getRelationShips());

		$this->url = $url_fe->valor;
		$this->factura = $factura;
		$this->pagos = $factura->pagos;
		$this->cliente = $factura->cliente;
		$this->proveedor = $factura->proveedor;
		$this->iva_inluido = $iva_inlucido;
		$this->detalles = $factura->detalles;
	}

	public abstract function getExtraParams(): array;
	public abstract function getEndpoint(): string;
	public abstract function getRelationShips(): array;

	private function getConfigApiFe(): array
	{
		$entorno = VariablesEntorno::whereIn('nombre', ['token_key_fe', 'set_test_id_fe', 'software_provider_id'])->get();

		$softwareProviderId = '';
		$bearerToken = '';
		$setTestId = '';

		if (count($entorno)) {
			$bearerToken = $entorno->firstWhere('nombre', 'token_key_fe');
			$bearerToken = $bearerToken ? $bearerToken->valor : '';

			$setTestId = $entorno->firstWhere('nombre', 'set_test_id_fe');
			$setTestId = $setTestId && $setTestId->valor ? '/' . $setTestId->valor	: '';

			$softwareProviderId = $entorno->firstWhere('nombre', 'software_provider_id');
			$softwareProviderId = $softwareProviderId ? $softwareProviderId->valor : '';
		}

		$this->softwareProviderId =  $softwareProviderId;

		return [$bearerToken, $setTestId];
	}

	public function getUrl()
	{
		$enviroment = env('APP_ENV') == 'local' ? '' : '';

		return $this->url . $this->getEndpoint() . $enviroment;
	}

	public function send()
	{
		[$bearerToken, $setTestId] = $this->getConfigApiFe();
		$params = $this->getParams();
		dd(json_encode($params));
		$url    = $this->getUrl() . $setTestId;
		$response = Http::withHeaders([
			'Content-Type'     => 'application/json',
			'X-Requested-With' => 'XMLHttpRequest',
			'Authorization'    => 'Bearer ' . $bearerToken,
		])->post($url, $params);

		$data = (object) $response->json();
		// Log::info([
		// 	'dian' => 'AbstractFESender',
		// 	'data' => $data,
		// ]);

		// ============================================================
		// 0) (NUEVO) Errores de validación Laravel: {message, errors}
		//    Normalmente llegan con HTTP 422 y sin 'status' en el body.
		// ============================================================
		if (property_exists($data, 'errors') && !empty((array) $data->errors)) {
			return [
				"status"         => $response->status() ?: 422,
				"message_object" => $data->message ?? 'Errores de validación',
				"error_message"  => (array) $data->errors,
				"json_response"  => json_encode($params),
				"zip_key"        => null,
			];
		}

		// ============================================================
		// 1) RESPUESTA 200 → ÉXITO
		// ============================================================
		if (property_exists($data, 'status') && $data->status == 200) {
			return [
				"status"  => $data->status,
				"cufe"    => $data->response['cufe']              ?? ($data->response['cude'] ?? null),
				"xml_url" => $data->response['XmlUrl']            ?? '',
				"mensaje" => $data->response['StatusDescription'] ?? '',
				"zip_key" => '',
			];
		}

		// ============================================================
		// 2) RESPUESTA 400 → revisar si es "documento ya procesado"
		// ============================================================
		if (property_exists($data, 'status') && $data->status == 400) {
			// 2.1) ¿Trae CUFE/CUDE en cualquier lugar?
			$cufe400 = $data->response['cufe']
					?? ($data->response['cude']             ?? null)
					?? ($data->response['response']['cufe'] ?? null)
					?? ($data->response['response']['cude'] ?? null)
					?? ($data->cude                         ?? null)
					?? ($data->cufe                         ?? null);

			$hasCufe = $cufe400 !== null;

			// 2.2) ¿Es "ya procesado"? → por 'message' o por mensajesValidacion
			$isAlreadyProcessed = false;

			if (isset($data->message) && (
				stripos($data->message, 'ya fue enviado') !== false ||
				stripos($data->message, 'ya fue procesado') !== false
			)) {
				$isAlreadyProcessed = true;
			}

			if (isset($data->response['mensajesValidacion']['string'])) {
				foreach ($data->response['mensajesValidacion']['string'] as $mensaje) {
					if (stripos($mensaje, 'Documento procesado anteriormente') !== false) {
						$isAlreadyProcessed = true;
						break;
					}
				}
			}

			if ($hasCufe && $isAlreadyProcessed) {
				return [
					"zip_key" => '',
					"status"  => 200,
					"cufe"    => $cufe400,
					"xml_url" => '',
					"mensaje" => $data->message ?? "Documento ya fue procesado anteriormente",
				];
			}
		}

		// ============================================================
		// 3) response.unexpected → error estructurado por reglas DIAN
		// ============================================================
		if (property_exists($data, 'response') && is_array($data->response)
			&& array_key_exists('unexpected', $data->response)) {

			$erroresOrganizados = [];
			foreach ($data->response['unexpected'] as $error) {
				$partes = explode(', ', $error, 2);
				if (count($partes) === 2) {
					$erroresOrganizados[$partes[0]] = [$partes[1]];
				}
			}

			return [
				"status"         => 500,
				"message_object" => 'Error al generar la factura',
				"error_message"  => $erroresOrganizados,
				"json_response"  => json_encode($params),
				"zip_key"        => null,
			];
		}

		// ============================================================
		// 4) status >= 500 → error interno
		// ============================================================
		if (property_exists($data, 'status') && $data->status >= 500) {
			return [
				"status"         => 500,
				"message_object" => ["Error interno: https://fe2.portafolioerp.com"],
			];
		}

		// ============================================================
		// 5) status >= 400 (400/401/403/404...) → error con detalle
		//    Con guard: solo accede a $data->data si existe.
		// ============================================================
		if (property_exists($data, 'status') && $data->status >= 400) {
			// Intentar extraer el detalle desde distintos formatos posibles
			$statusDescription = $data->data['StatusDescription']
							?? ($data->response['mensaje']            ?? null)
							?? ($data->response['StatusDescription']  ?? null)
							?? ($data->message                        ?? null);

			$errorMessage = $data->data['ErrorMessage']
						?? ($data->response['mensajesValidacion'] ?? null)
						?? ($data->response['unexpected']         ?? null)
						?? ($data->errors                         ?? null);

			$zipKey = $data->data['ZipKey'] ?? null;

			return [
				"status"         => $data->status,
				"message_object" => $statusDescription,
				"error_message"  => $errorMessage,
				"json_response"  => json_encode($params),
				"zip_key"        => $zipKey,
			];
		}

		// ============================================================
		// 6) cuds (contingencia / proceso especial)
		// ============================================================
		if (property_exists($data, 'cuds')) {
			return [
				"status"  => 200,
				"cuds"    => $data->cuds,
				"mensaje" => $data->message ?? 'Documento generado',
				"xml"     => $data->invoicexml ?? null,
				"data"    => $data,
				"zip_key" => null,
			];
		}

		// ============================================================
		// 7) FALLBACK FINAL: si trae CUFE/CUDE en cualquier lugar, éxito
		// ============================================================
		$cufeLegacy = $data->cude
				?? ($data->cufe                         ?? null)
				?? ($data->response['cufe']             ?? null)
				?? ($data->response['cude']             ?? null)
				?? ($data->response['response']['cufe'] ?? null)
				?? ($data->response['response']['cude'] ?? null)
				?? ($data->data['cufe']                 ?? null)
				?? ($data->data['cude']                 ?? null);

		if ($cufeLegacy !== null) {
			return [
				"zip_key" => null,
				"status"  => 200,
				"cufe"    => $cufeLegacy,
				"xml_url" => $data->urlinvoicexml
								?? ($data->response['XmlUrl'] ?? ($data->data['XmlUrl'] ?? '')),
				"mensaje" => $data->message
								?? ($data->response['StatusDescription'] ?? 'Documento generado'),
			];
		}

		// ============================================================
		// 8) ÚLTIMO RECURSO: estructura 'data' clásica (SendTestSetAsync)
		//    Se protege por completo con propiedad existente.
		// ============================================================
		if (property_exists($data, 'data')) {
			$zipKey = $data->data->ResponseDian['Envelope']['Body']['SendTestSetAsyncResponse']['SendTestSetAsyncResult']['ZipKey'] ?? null;

			return [
				"zip_key" => $zipKey,
				"status"  => $data->status ?? 200,
				"cufe"    => $data->data['cufe']              ?? null,
				"xml_url" => $data->data['XmlUrl']            ?? '',
				"mensaje" => $data->data['StatusDescription'] ?? 'Documento generado',
			];
		}

		// ============================================================
		// 9) Nada coincidió → error estructurado (nunca explota)
		// ============================================================
		\Log::error('[FE sendEvent] 500', [
			"error_message"  => "No contiene data ni estructura compatible.",
			'json_response' => json_encode($data),
		]);

		return [
			"status"         => 500,
			"message_object" => "Respuesta de la API con formato desconocido",
			"error_message"  => "No contiene data ni estructura compatible.",
			"json_response"  => json_encode($data),
			"zip_key"        => null,
		];
	}

	/**
	 * Envía un evento (acuse, aceptación, etc.) al API de FE.
	 * Usa getExtraParams() como body del request y no arma el payload de factura.
	 *
	 * @return array [
	 *   'success'  => bool,
	 *   'status'   => int|null,
	 *   'message'  => string|null,
	 *   'error'    => string|null,
	 *   'raw'      => object|null,
	 * ]
	 */
	public function sendEvent(): array
	{
		[$bearerToken, $setTestId] = $this->getConfigApiFe();
		$params = $this->getExtraParams();
		$url    = $this->getUrl() . $setTestId;

		try {
			$response = \Illuminate\Support\Facades\Http::withHeaders([
				'Content-Type'     => 'application/json',
				'X-Requested-With' => 'XMLHttpRequest',
				'Authorization'    => 'Bearer ' . $bearerToken,
			])
				->timeout(90)
				->connectTimeout(15)
				->post($url, $params);

			// Sanitizar UTF-8 antes de parsear (por el bug del API de FE)
			$bodyRaw   = $response->body();
			$bodyClean = mb_convert_encoding($bodyRaw, 'UTF-8', 'UTF-8');
			if (!mb_check_encoding($bodyClean, 'UTF-8')) {
				$bodyClean = preg_replace('/[^\x09\x0A\x0D\x20-\x7E\xC2-\xF4][\x80-\xBF]*/', '?', $bodyClean);
			}

			$data = json_decode($bodyClean);
			if (json_last_error() !== JSON_ERROR_NONE) {
				return [
					'success' => false,
					'status'  => $response->status(),
					'message' => 'El API de FE devolvió un response no parseable: ' . json_last_error_msg(),
					'error'   => 'json_decode: ' . json_last_error_msg(),
					'raw'     => ['body_head' => mb_substr($bodyClean, 0, 1000)],
				];
			}
			$data = (object) $data;

			// ============================================================
			// 1) Error explícito del API (success:false en la raíz)
			// ============================================================
			$bodySuccess = property_exists($data, 'success') ? (bool) $data->success : null;

			if ($bodySuccess === false) {
				return [
					'success' => false,
					'status'  => $response->status(),
					'message' => $data->message ?? 'El API rechazó el evento',
					'error'   => $data->errors
						?? ($data->response['mensajesValidacion']
							?? ($data->response['unexpected'] ?? $data->message)),
					'raw'     => $data,
				];
			}

			// ============================================================
			// 2) Error HTTP real (4xx / 5xx)
			// ============================================================
			if (!$response->successful()) {
				$errorDetail = $data->message
					?? ($data->response['mensajesValidacion']
						?? ($data->response['unexpected']
							?? ($data->errors ?? null)));

				return [
					'success' => false,
					'status'  => $response->status(),
					'message' => $data->message ?? 'Error HTTP al enviar el evento',
					'error'   => $errorDetail,
					'raw'     => $data,
				];
			}

			// ============================================================
			// 3) NUEVO: revisar la respuesta interna de la DIAN
			//    Aunque el API diga success:true, la DIAN puede rechazar.
			// ============================================================
			$resultDian = $data->ResponseDian
							->Envelope
							->Body
							->SendEventUpdateStatusResponse
							->SendEventUpdateStatusResult
							?? null;

			if ($resultDian) {
				$isValid     = (string) ($resultDian->IsValid ?? '');
				$statusCode  = (string) ($resultDian->StatusCode ?? '');
				$statusDesc  = (string) ($resultDian->StatusDescription ?? '');
				$statusMsg   = (string) ($resultDian->StatusMessage ?? '');
				$errorDian   = $resultDian->ErrorMessage->string ?? null;
				$cude        = $data->cude ?? null;

				// 3.1) Rechazado por la DIAN (IsValid = false o StatusCode = 99)
				if ($isValid === 'false' || $statusCode === '99') {
					$detalleError = is_array($errorDian)
						? implode(' | ', $errorDian)
						: (string) $errorDian;

					return [
						'success' => false,
						'status'  => 422,
						'message' => 'La DIAN rechazó el acuse: ' . ($detalleError ?: $statusDesc ?: 'sin detalle'),
						'error'   => [
							'IsValid'           => $isValid,
							'StatusCode'        => $statusCode,
							'StatusDescription' => $statusDesc,
							'StatusMessage'     => $statusMsg,
							'ErrorMessage'      => $detalleError,
						],
						'cude'    => $cude,
						'raw'     => $data,
					];
				}

				// 3.2) Aceptado por la DIAN
				return [
					'success' => true,
					'status'  => $response->status(),
					'message' => $data->message
						?? ($statusDesc ?: 'Evento aceptado por la DIAN'),
					'error'   => null,
					'cude'    => $cude,
					'raw'     => $data,
				];
			}

			// ============================================================
			// 4) Fallback: API dice success:true pero sin estructura DIAN reconocible
			// ============================================================
			return [
				'success' => true,
				'status'  => $response->status(),
				'message' => $data->message
					?? ($data->response['StatusDescription'] ?? 'Evento enviado con éxito'),
				'error'   => null,
				'raw'     => $data,
			];

		} catch (\Illuminate\Http\Client\ConnectionException $e) {
			\Log::error('[FE sendEvent] timeout/conexión', [
				'url'   => $url,
				'error' => $e->getMessage(),
			]);

			return [
				'success' => false,
				'status'  => null,
				'message' => 'La DIAN tardó demasiado en responder. Intenta nuevamente en unos minutos.',
				'error'   => $e->getMessage(),
				'raw'     => null,
			];
		} catch (\Throwable $e) {
			\Log::error('[FE sendEvent] excepción', [
				'url'   => $url,
				'error' => $e->getMessage(),
				'file'  => $e->getFile(),
				'line'  => $e->getLine(),
			]);

			return [
				'success' => false,
				'status'  => null,
				'message' => 'Excepción al enviar el evento',
				'error'   => $e->getMessage(),
				'raw'     => null,
			];
		}
	}

	public function getParams(): array
	{
		$fechaManual = $this->factura->fecha_manual ? Carbon::parse($this->factura->fecha_manual) : null;
		$esHoy = $fechaManual && $fechaManual->isToday();
		
		$params = [
			'number' => $this->factura->consecutivo,
			'prefix' => $this->factura->resolucion->prefijo,
			'type_document_id' => CodigoDocumentoDianTypes::getIdTipoDocumentoDian($this->factura->codigo_tipo_documento_dian),
			'date' => $esHoy ? $fechaManual->toDateString() : Carbon::now()->toDateString(),
			'time' => $esHoy ? Carbon::parse($this->factura->created_at)->toTimeString() : Carbon::now()->toTimeString(),
			'software-provider' => ['provider_id' => $this->softwareProviderId],
			'allowance_charges' => [],
			'tax_totals' => $this->taxTotals([1]),
			"withholding_tax_totals" => $this->taxTotals([5, 6]),
		];
		
		if (empty($params["withholding_tax_totals"])) {
			unset($params["withholding_tax_totals"]);
		}
		
		return array_merge($params, $this->getExtraParams());
	}

	public function taxTotals($taxs = [1, 5, 6])
	{
		$dataTaxTotals = [
			"iva" => [],
			"reteIva" => [],
			"reteFuente" => [],
		];
		
		// AGREGAR DETALLE DE LOS ITEMS
		foreach ($this->detalles as $detalle) {
			foreach ($taxs as $tax) {
				switch ($tax) {
					case 1: //IVA
						if (!empty($dIva = $this->taxTotalsDetalle($detalle, [1]))) {
							$dataTaxTotals['iva'][] = $dIva[0];
						}
						break;
					case 5: // RETE IVA
						if (!empty($dRete = $this->taxTotalsDetalle($detalle, [5])) && floatval($dRete[0]["tax_amount"]) != 0) {
							$dataTaxTotals['reteIva'][] = $dRete[0];
						}
						break;
					case 6: // RETE FUENTE
						if (!empty($dFuente = $this->taxTotalsDetalle($detalle, [6])) && floatval($dFuente[0]["tax_amount"]) != 0) {
							$dataTaxTotals['reteFuente'][] = $dFuente[0];
						}
						break;
				}
			}
		}

		$taxTotals = [];
		
		// Procesar IVA (tax_id = 1) - Separar por porcentaje en objetos individuales
		if (!empty($dataTaxTotals['iva'])) {
			$agrupados = $this->agruparPorPorcentaje($dataTaxTotals['iva']);
			// Para múltiples porcentajes, crear un objeto por cada porcentaje
			foreach ($agrupados as $percent => $grupo) {
				$taxTotals[] = [
					'tax_id' => 1,
					'tax_amount' => round($grupo['tax_amount'], 2),
					'percent' => floatval($percent),
					'taxable_amount' => round($grupo['taxable_amount'], 2)
				];
			}
		}
		
		// Procesar RETE IVA (tax_id = 5) - Misma lógica
		if (!empty($dataTaxTotals['reteIva'])) {
			$agrupados = $this->agruparPorPorcentaje($dataTaxTotals['reteIva']);
			foreach ($agrupados as $percent => $grupo) {
				$taxTotals[] = [
					'tax_id' => 5,
					'tax_amount' => round($grupo['tax_amount'], 2),
					'percent' => floatval($percent),
					'taxable_amount' => round($grupo['taxable_amount'], 2)
				];
			}
		}
		
		// Procesar RETE FUENTE (tax_id = 6) - Misma lógica
		if (!empty($dataTaxTotals['reteFuente'])) {
			$agrupados = $this->agruparPorPorcentaje($dataTaxTotals['reteFuente']);
			foreach ($agrupados as $percent => $grupo) {
				$taxTotals[] = [
					'tax_id' => 6,
					'tax_amount' => round($grupo['tax_amount'], 2),
					'percent' => floatval($percent),
					'taxable_amount' => round($grupo['taxable_amount'], 2)
				];
			}
		}
		
		return $taxTotals;
	}

	/**
	 * Consulta el estado de un ZIP en la DIAN.
	 *
	 * @param string $zipKey  Clave ZIP devuelta al momento del envío
	 * @return array [
	 *   'success' => bool,
	 *   'is_valid' => bool,
	 *   'cufe' => string|null,
	 *   'status_code' => int|null,     // código DIAN (0 = válido, 99 = rechazado, etc.)
	 *   'status_description' => string|null,
	 *   'raw' => object|null,          // respuesta completa por si necesitas más
	 *   'error' => string|null,        // si hubo excepción o error HTTP
	 * ]
	 */
	public function consultarZip(string $zipKey): array
	{
		$bearerToken = VariablesEntorno::where('nombre', 'token_key_fe')->first();
		$bearerToken = $bearerToken ? $bearerToken->valor : '';

		// El endpoint de estado no depende del sender, es fijo en la API de FE
		$baseUrl = rtrim($this->url, '/');
		$url     = "{$baseUrl}/status/zip/{$zipKey}";

		try {
			$response = Http::withHeaders([
				'Content-Type'     => 'application/json',
				'X-Requested-With' => 'XMLHttpRequest',
				'Authorization'    => 'Bearer ' . $bearerToken,
			])->post($url);

			$data = (object) $response->json();

			info('[FE consultarZip] ' . $url, ['response' => $data]);

			if (!$response->successful()) {
				return [
					'success'            => false,
					'is_valid'           => false,
					'cufe'               => null,
					'status_code'        => $response->status(),
					'status_description' => null,
					'raw'                => $data,
					'error'              => "HTTP {$response->status()} al consultar ZIP {$zipKey}",
				];
			}

			$dianResponse = $data->ResponseDian['Envelope']['Body']['GetStatusZipResponse']['GetStatusZipResult']['DianResponse'] ?? null;

			if (!$dianResponse) {
				return [
					'success'            => false,
					'is_valid'           => false,
					'cufe'               => null,
					'status_code'        => null,
					'status_description' => null,
					'raw'                => $data,
					'error'              => 'La respuesta no contiene DianResponse (ZIP aún en proceso o formato inesperado)',
				];
			}

			$isValid           = ($dianResponse['IsValid'] ?? 'false') === 'true';
			$statusCode        = $dianResponse['StatusCode'] ?? null;
			$statusDescription = $dianResponse['StatusDescription'] ?? null;
			$cufe              = $dianResponse['XmlDocumentKey'] ?? null;

			return [
				'success'            => true,
				'is_valid'           => $isValid,
				'cufe'               => $cufe,
				'status_code'        => $statusCode,
				'status_description' => $statusDescription,
				'raw'                => $data,
				'error'              => null,
			];

		} catch (\Throwable $e) {
			return [
				'success'            => false,
				'is_valid'           => false,
				'cufe'               => null,
				'status_code'        => null,
				'status_description' => null,
				'raw'                => null,
				'error'              => $e->getMessage(),
			];
		}
	}

	protected function paymentForm()
	{
		$paymentForm = [];

		// Si no hay pagos, forzar contado
		if (empty($this->pagos) || count($this->pagos) === 0) {
			return [[
				'payment_form_id'   => 1,        // 1 = contado
				'payment_method_id' => '1',      // instrumento no definido
			]];
		}

		foreach ($this->pagos as $pago) {
			// ------------------------------------------------------------
			// Determinar si es CRÉDITO: la cuenta contable del pago debe ser CxC
			// ------------------------------------------------------------
			$esCredito = false;

			$cuenta = $pago->forma_pago->cuenta ?? null;
			if ($cuenta) {
				// PlanCuentas::tipos_cuenta() devuelve colección de PlanCuentasTipo
				$tiposCuenta = $cuenta->tipos_cuenta ?? collect();

				foreach ($tiposCuenta as $tipoCuenta) {
					if ((int) $tipoCuenta->id_tipo_cuenta === PlanCuentasTipo::TIPO_CUENTA_CXC) {
						$esCredito = true;
						break;
					}
				}
			}

			// ------------------------------------------------------------
			// payment_form_id: 1 = contado, 2 = crédito
			// ------------------------------------------------------------
			$payment_form_id = $esCredito ? 2 : 1;

			// ------------------------------------------------------------
			// payment_method_id (medio de pago DIAN)
			//   Se toma del código de FacTipoFormasPago, con fallback 'ZZZ'
			//   (acuerdo mutuo) cuando no está definido.
			// ------------------------------------------------------------
			$tipoPagoCodigo   = $pago->forma_pago->tipoFormaPago->codigo ?? null;
			$payment_method_id = $tipoPagoCodigo ?: 'ZZZ';

			$item = [
				'payment_form_id'   => $payment_form_id,
				'payment_method_id' => $payment_method_id,
			];

			// ------------------------------------------------------------
			// Solo las facturas a CRÉDITO llevan payment_due_date
			// ------------------------------------------------------------
			if ($payment_form_id === 2) {
				$dueDate = $this->factura->fecha_vencimiento
					?? date('Y-m-d', strtotime($this->factura->fecha_manual . ' + 30 days'));

				$item['payment_due_date'] = $dueDate;
			}

			$paymentForm[] = $item;
		}

		return $paymentForm;
	}

	protected function invoiceLines()
	{
		$invoiceLines = [];

		foreach ($this->detalles as $key => $detalle) {

			$line_extension_amount = $this->iva_inluido
				? ($detalle->subtotal - $detalle->descuento_valor)
				: (($detalle->costo * $detalle->cantidad) - $detalle->descuento_valor);

			$price_amount = $this->iva_inluido
				? number_format($detalle->subtotal / $detalle->cantidad, 2, '.', '')
				: (intval($detalle->iva_porcentaje)
					? number_format($detalle->costo * (1 + ($detalle->iva_porcentaje / 100)), 2, '.', '')
					: $detalle->costo);

			$linea = [
				"unit_measure_id" => 642,
				"invoiced_quantity" => $detalle->cantidad,
				"line_extension_amount" => number_format($line_extension_amount, 2, '.', ''),
				"free_of_charge_indicator" => false,
				"tax_totals" => $this->taxTotalsDetalle($detalle, [1, 5]),
				"description" => $detalle->producto->nombre,
				"code" => $detalle->producto->codigo,
				"type_item_identification_id" => 1,
				"price_amount" => $price_amount,
				"base_quantity" => 1
			];

			// Solo las líneas que realmente tengan descuento llevan allowance_charges
			if ($detalle->descuento_valor > 0) {
				$linea["allowance_charges"] = $this->totalDescuento($detalle);
			}

			$invoiceLines[] = $linea;
		}

		return $invoiceLines;
	}
	/**
	 * @param object $detalle
	 * @param array $data = 1: IVA, 5: RETE IVA, 6: RETE FUENTE
	 *
	 * @return array
	 */
	protected function taxTotalsDetalle($detalle, $data = [1, 5, 6])
	{
		$taxTotalsDetalle = [];
		$impuestos = $this->impuesto($detalle);

		foreach ($impuestos as $impuesto) {
			$existencia = $data ? in_array($impuesto['tax_id'], $data) : true;
			if ($existencia) {
				
				if (intval($impuesto['tax_amount']) || $impuesto['tax_id'] == 1) {
					$taxTotalsDetalle[] = $this->decoreTax($impuesto);
				}
			}
		}

		return $taxTotalsDetalle;
	}

	private function totalDescuento($detalle)
	{
		$descuento[] = [
			"charge_indicator" => false,
			"allowance_charge_reason" => $detalle->descuento_valor,
			"amount" => $detalle->descuento_valor,
			"base_amount" => $detalle->subtotal
		];
		return $descuento;
	}

	private function impuesto($detalle)
	{
		// Calcular base correcta según si IVA está incluido o no
		$base_iva = $detalle->subtotal - $detalle->descuento_valor;
		$base_retefuente = $detalle->subtotal - $detalle->descuento_valor;
		$base_reteiva = $detalle->iva_valor;

		$impuestos = [
			[
				"tax_id" => 1, //IVA
				"tax_amount" => $detalle->iva_valor,
				"percent" => $detalle->iva_porcentaje ?? "0.00",
				"taxable_amount" => number_format($base_iva, 2, '.', '')
			],
			[
				"tax_id" => 5, // RETE IVA
				"tax_amount" => "0.00",
				"tax_amount" => $detalle->valor_rete_iva ?? "0.00",
				"percent" => $detalle->porcentaje_rete_iva ?? "0.00",
				"taxable_amount" => number_format($base_reteiva, 2, '.', '')
			],
			[
				"tax_id" => 6, // RETE FUENTE
				"tax_amount" => $this->factura->total_rete_fuente,
				"percent" => $detalle->porcentaje_rete_fuente ?? "0.00",
				"taxable_amount" => number_format($base_retefuente, 2, '.', '')
			],
		];
		return $impuestos;
	}

	private function decoreTax($data)
	{
		return [
			"tax_id" => $data['tax_id'],
			"tax_amount" => $data['tax_amount'],
			"percent" => floatval($data['tax_amount']) > 0 ? $data['percent'] : '0.00',
			"taxable_amount" => number_format($data['taxable_amount'], 2, '.', '')
		];
	}

	/**
	 * Agrupa los impuestos por porcentaje y suma las bases y montos
	 * 
	 * @param array $items
	 * @return array
	 */
	private function agruparPorPorcentaje($items)
	{
		$agrupados = [];
		
		foreach ($items as $item) {
			$percent = $item['percent'];
			
			if (!isset($agrupados[$percent])) {
				$agrupados[$percent] = [
					'tax_id' => $item['tax_id'],
					'tax_amount' => 0,
					'percent' => $percent,
					'taxable_amount' => 0,
					'items' => []
				];
			}
			
			$agrupados[$percent]['tax_amount'] += floatval($item['tax_amount']);
			$agrupados[$percent]['taxable_amount'] += floatval($item['taxable_amount']);
			$agrupados[$percent]['items'][] = $item;
		}
		
		return $agrupados;
	}

	/**
	 * Construye el objeto tax_total para la DIAN
	 * 
	 * @param int $taxId
	 * @param array $agrupados
	 * @return array
	 */
	private function buildTaxTotal($taxId, $agrupados)
	{
		$totalTaxAmount = 0;
		$totalTaxableAmount = 0;
		
		foreach ($agrupados as $percent => $grupo) {
			$totalTaxAmount += $grupo['tax_amount'];
			$totalTaxableAmount += $grupo['taxable_amount'];
		}
		
		return [
			'tax_id' => $taxId,
			'tax_amount' => round($totalTaxAmount, 2),
			'percent' => null,  // Cuando hay múltiples porcentajes, percent va null
			'taxable_amount' => round($totalTaxableAmount, 2),
			'tax_subtotal' => $this->buildTaxSubtotal($agrupados)  // Los detalles van aquí
		];
	}

	private function buildTaxSubtotal($agrupados)
	{
		$taxSubtotal = [];
		
		foreach ($agrupados as $percent => $grupo) {
			$taxSubtotal[] = [
				'tax_id' => $grupo['tax_id'],
				'tax_amount' => round($grupo['tax_amount'], 2),
				'percent' => floatval($percent),
				'taxable_amount' => round($grupo['taxable_amount'], 2)
			];
		}
		
		return $taxSubtotal;
	}


}
