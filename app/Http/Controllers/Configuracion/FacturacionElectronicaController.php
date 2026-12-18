<?php

namespace App\Http\Controllers\Configuracion;

use Illuminate\Http\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Client\ConnectionException;
use App\Http\Controllers\Controller;
use App\Helpers\FacturaElectronica\Fe2HabilitacionClient;
//MODELS
use App\Models\Empresas\Empresa;
use App\Models\Empresas\Ciudades;
use App\Models\Empresas\Departamentos;
use App\Models\Empresas\ResponsabilidadesTributarias;
use App\Models\Sistema\VariablesEntorno;

/**
 * Habilitación de facturación electrónica ante la DIAN, usando el API de Fe2.
 * Pestaña "Facturación electrónica" de Entorno.
 */
class FacturacionElectronicaController extends Controller
{
	/** Responsabilidades del RUT (casilla 53) que la DIAN acepta en la factura, en orden de prioridad. */
	const RESPONSABILIDADES_FE = ['13' => 'O-13', '15' => 'O-15', '23' => 'O-23', '47' => 'O-47'];

	public function __construct(private Fe2HabilitacionClient $fe2)
	{
	}

	public function estado(Request $request)
	{
		$empresa = $this->empresa($request);
		$conectada = $this->fe2->token() !== '';

		$respuesta = [
			'success' => true,
			'conectada' => $conectada,
			'set_test_id' => VariablesEntorno::where('nombre', 'set_test_id_fe')->value('valor'),
			'empresa' => $this->datosEmpresa($empresa),
			'fe2' => null,
		];

		if ($conectada) {
			try {
				$estado = $this->fe2->estado();
				$respuesta['fe2'] = $estado->successful() ? $estado->json('estado') : null;
				$respuesta['fe2_error'] = $estado->successful() ? null : ($estado->json('message') ?? 'Fe2 no respondió el estado.');
			} catch (ConnectionException $e) {
				$respuesta['fe2_error'] = 'No hay conexión con Fe2.';
			}
		}

		return response()->json($respuesta);
	}

	/** Paso 1: crea la empresa en Fe2 con los datos de PortafolioERP y guarda el token. */
	public function crearEmpresa(Request $request)
	{
		$request->validate([
			'id_ciudad' => 'required|integer',
			'direccion' => 'required|string|min:3|max:255',
			'telefono' => 'required|numeric|digits_between:7,10',
			'email' => 'required|email',
			'regimen' => 'required|in:48,49',
			'responsabilidad' => 'required|in:O-13,O-15,O-23,O-47,R-99-PN',
			'matricula_mercantil' => 'nullable|string|max:60',
		]);

		$empresa = $this->empresa($request);

		if ($this->fe2->token() !== '') {
			return $this->error('Esta empresa ya está conectada con Fe2.', 409);
		}
		if (!config('services.fe2.admin_token') || !$this->fe2->urlRegistro()) {
			return $this->error('Falta configurar FE2_URL y FE2_ADMIN_TOKEN en el servidor de PortafolioERP.', 500);
		}

		$municipio = $this->codigoDane($request->id_ciudad);
		if (!$municipio) {
			return $this->error('La ciudad seleccionada no tiene código DANE.');
		}

		$juridica = (int) $empresa->tipo_contribuyente === 1;

		$respuesta = $this->llamar(fn () => $this->fe2->crearEmpresa([
			'nit' => $empresa->nit,
			'dv' => $empresa->dv,
			'business_name' => $this->nombreEmpresa($empresa),
			'email' => $request->email,
			'phone' => $request->telefono,
			'address' => $request->direccion,
			'merchant_registration' => $request->matricula_mercantil,
			'tipo_documento' => $juridica ? '31' : '13',
			'tipo_organizacion' => $juridica ? '1' : '2',
			'regimen' => $request->regimen,
			'responsabilidad' => $request->responsabilidad,
			'municipio' => $municipio,
		]));

		if (!$respuesta->successful()) {
			return $this->desdeFe2($respuesta);
		}

		if (!$respuesta->json('token')) {
			return $this->error('Fe2 no devolvió el token de la empresa.', 502);
		}

		$this->fe2->guardarConexion($respuesta->json('token'));

		return response()->json(['success' => true, 'message' => 'Empresa registrada. El token quedó guardado en el entorno.']);
	}

	/** Paso 2: certificado digital .p12 */
	public function certificado(Request $request)
	{
		$request->validate([
			'certificado' => 'required|file|max:2048',
			'password' => 'required|string',
		]);

		$this->empresa($request);
		$binario = file_get_contents($request->file('certificado')->getRealPath());
		$respuesta = $this->llamar(fn () => $this->fe2->subirCertificado($binario, $request->password));

		if (!$respuesta->successful() || $respuesta->json('success') === false) {
			return $this->desdeFe2($respuesta, 'No se pudo cargar el certificado. Revisa el archivo y la contraseña.');
		}

		return response()->json(['success' => true, 'message' => 'Certificado cargado.']);
	}

	/** Paso 3: saca el enlace de acceso del correo de la DIAN (no se guarda). */
	public function enlace(Request $request)
	{
		$request->validate(['texto' => 'required|string']);
		$this->empresa($request);

		$respuesta = $this->llamar(fn () => $this->fe2->extraerEnlace($request->texto));

		if (!$respuesta->successful()) {
			return $this->desdeFe2($respuesta);
		}

		return response()->json([
			'success' => true,
			'enlace' => $respuesta->json('enlace'),
			'ambiente' => $respuesta->json('ambiente'),
		]);
	}

	/** Paso 3: Fe2 entra a la DIAN con el enlace, registra el software y trae los datos. */
	public function automatica(Request $request)
	{
		$request->validate([
			'texto' => 'required|string|max:200000',
			'autorizo' => 'required|accepted',
		], [
			'texto.required' => 'Pega el enlace o el correo de la DIAN.',
			'autorizo.*' => 'Marca la autorización para registrar el software en la DIAN.',
		]);

		$this->empresa($request);
		set_time_limit(300);
		$respuesta = $this->llamar(fn () => $this->fe2->configurarAutomatica($request->texto));

		if (!$respuesta->successful()) {
			return $this->desdeFe2($respuesta);
		}
		if (!$respuesta->json('test_set_id')) {
			return $this->error('Fe2 no devolvió el TestSetId.', 502);
		}

		// Mientras exista, las facturas se envían al set de pruebas de la DIAN.
		VariablesEntorno::updateOrCreate(['nombre' => 'set_test_id_fe'], ['valor' => $respuesta->json('test_set_id')]);

		return response()->json(['success' => true, 'message' => $respuesta->json('message')]);
	}

	/** Paso 4 (manual): SoftwareID, PIN y TestSetId de la DIAN. */
	public function configurar(Request $request)
	{
		$data = $request->validate([
			'software_id' => 'required|uuid',
			'pin' => 'required|digits_between:3,10',
			'test_set_id' => 'required|uuid',
		]);

		$this->empresa($request);
		$respuesta = $this->llamar(fn () => $this->fe2->configurar($data['software_id'], $data['pin'], $data['test_set_id']));

		if (!$respuesta->successful()) {
			return $this->desdeFe2($respuesta);
		}

		// Mientras exista, las facturas se envían al set de pruebas de la DIAN.
		VariablesEntorno::updateOrCreate(['nombre' => 'set_test_id_fe'], ['valor' => $data['test_set_id']]);

		return response()->json(['success' => true, 'message' => 'Datos de la DIAN configurados.']);
	}

	private function empresa(Request $request): Empresa
	{
		$empresa = Empresa::where('token_db', $request->user()['has_empresa'])->firstOrFail();

		copyDBConnection($empresa->servidor ?: 'sam', 'sam');
		setDBInConnection('sam', $empresa->token_db);

		return $empresa;
	}

	/** Datos que ya tiene PortafolioERP, para prellenar el paso 1. */
	private function datosEmpresa(Empresa $empresa): array
	{
		$codigos = ResponsabilidadesTributarias::whereIn('id', array_filter(explode(',', (string) $empresa->codigos_responsabilidades)))
			->pluck('codigo')
			->map(fn ($c) => ltrim($c, '0'))
			->all();

		$responsabilidad = 'R-99-PN';
		foreach (self::RESPONSABILIDADES_FE as $codigoRut => $codigoFe) {
			if (in_array(ltrim($codigoRut, '0'), $codigos, true)) {
				$responsabilidad = $codigoFe;
				break;
			}
		}

		return [
			'nit' => $empresa->nit,
			'dv' => $empresa->dv,
			'nombre' => $this->nombreEmpresa($empresa),
			'email' => $empresa->email,
			'telefono' => $empresa->telefono,
			'direccion' => $empresa->direccion,
			'regimen' => in_array('48', $codigos, true) ? '48' : '49',
			'responsabilidad' => $responsabilidad,
		];
	}

	private function nombreEmpresa(Empresa $empresa): string
	{
		if ($empresa->razon_social) {
			return $empresa->razon_social;
		}

		return trim(implode(' ', array_filter([
			$empresa->primer_nombre, $empresa->otros_nombres, $empresa->primer_apellido, $empresa->segundo_apellido,
		]))) ?: (string) $empresa->nombre;
	}

	/** Código DANE de 5 dígitos: departamento (2) + municipio (3). */
	private function codigoDane($idCiudad): ?string
	{
		$ciudad = Ciudades::find($idCiudad);
		$departamento = $ciudad ? Departamentos::find($ciudad->id_departamento) : null;

		if (!$ciudad || !$departamento || $ciudad->codigo === null || $departamento->codigo === null) {
			return null;
		}

		return str_pad($departamento->codigo, 2, '0', STR_PAD_LEFT) . str_pad($ciudad->codigo, 3, '0', STR_PAD_LEFT);
	}

	private function llamar(callable $peticion): Response
	{
		try {
			return $peticion();
		} catch (ConnectionException $e) {
			abort(response()->json(['success' => false, 'message' => 'No hay conexión con Fe2.'], 502));
		}
	}

	private function desdeFe2(Response $respuesta, ?string $porDefecto = null)
	{
		$errores = $respuesta->json('errors');
		$mensaje = $errores
			? collect($errores)->flatten()->implode(' ')
			: ($respuesta->json('message') ?? $porDefecto ?? 'Fe2 rechazó la solicitud.');

		$status = $respuesta->status() >= 400 ? $respuesta->status() : 422;
		// 401/403 de Fe2 no significan que el usuario de PortafolioERP no tenga sesión.
		if (in_array($status, [401, 403], true)) {
			$status = 502;
			$mensaje = 'Fe2 rechazó el token de conexión. Revisa la configuración de facturación electrónica.';
		}

		return $this->error($mensaje, $status);
	}

	private function error(string $mensaje, int $status = 422)
	{
		return response()->json(['success' => false, 'message' => $mensaje], $status);
	}
}
