<?php

namespace App\Http\Controllers\Configuracion;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Helpers\Pasarelas\WompiPasarela;
use App\Helpers\Pasarelas\PasarelaException;
use App\Http\Services\CobroEnLineaService;
use App\Http\Services\ReciboEnLineaService;
//MODELS
use App\Models\Empresas\Empresa;
use App\Models\Empresas\CobroEnLinea;
use App\Models\Empresas\PasarelaEmpresa;
use App\Models\Sistema\PlanCuentas;
use App\Models\Sistema\Comprobantes;
use App\Models\Sistema\FacFormasPago;
use App\Models\Sistema\PlanCuentasTipo;

/** Pestaña "Aplicaciones" de Entorno: la cuenta de Wompi y Mercado Pago de la empresa. */
class AplicacionesController extends Controller
{
    private const SECRETOS = ['wompi' => ['publica', 'privada', 'integridad'], 'mercadopago' => ['token']];

    public function index(Request $request)
    {
        $empresa = $this->empresa($request);
        $cuentas = PasarelaEmpresa::where('id_empresa', $empresa->id)->get()->keyBy('pasarela');

        return response()->json([
            'success' => true,
            'apps' => collect(PasarelaEmpresa::NOMBRES)->map(fn ($nombre, $id) => $this->estado($id, $nombre, $cuentas->get($id), $empresa))->values(),
            'comprobantes' => $this->comprobantes()->get(['id', 'codigo', 'nombre']),
            'formas_pago' => $this->formasPago()->get(['id', 'nombre']),
            'anticipos' => $this->anticipos()->get(['id', 'cuenta', 'nombre']),
            'cobros' => CobroEnLinea::where('id_empresa', $empresa->id)
                ->whereIn('estado', ['aprobado', 'anulado'])
                // Primero lo que necesita atención
                ->orderByRaw("contable = 'pendiente' DESC")->orderByDesc('id')->limit(20)->get()
                ->map(fn ($c) => [
                    'id' => $c->id,
                    'fecha' => $c->pagado_en?->format('Y-m-d H:i'),
                    'cliente' => $c->nombre_nit,
                    'valor' => $c->valor,
                    'pasarela' => PasarelaEmpresa::NOMBRES[$c->pasarela] ?? $c->pasarela,
                    'estado' => $c->estado,
                    'contable' => $c->contable,
                    'error' => $c->contable_error,
                    'con_recibo' => (bool) $c->id_recibo,
                ]),
        ]);
    }

    public function guardar(Request $request, string $pasarela)
    {
        $empresa = $this->empresa($request);
        abort_unless(isset(self::SECRETOS[$pasarela]), 404);

        $request->validate([
            'activo' => 'required|boolean',
            'modo' => 'nullable|in:pruebas,produccion',
            'id_comprobante' => 'required|integer',
            'id_forma_pago' => 'required|integer',
            'id_cuenta_anticipo' => 'nullable|integer',
            'credenciales' => 'nullable|array',
            'credenciales.*' => 'nullable|string|max:300',
        ], [
            'id_comprobante.*' => 'Elige el comprobante del recibo.',
            'id_forma_pago.*' => 'Elige la forma de pago.',
        ]);

        if (!$this->comprobantes()->whereKey($request->id_comprobante)->exists()) return $this->error('Elige el comprobante del recibo.');
        if (!$this->formasPago()->whereKey($request->id_forma_pago)->exists()) return $this->error('Elige la forma de pago.');
        if ($request->id_cuenta_anticipo && !$this->anticipos()->whereKey($request->id_cuenta_anticipo)->exists()) return $this->error('Elige la cuenta de anticipos.');

        $cuenta = PasarelaEmpresa::firstOrNew(['id_empresa' => $empresa->id, 'pasarela' => $pasarela]);
        $nuevas = array_filter(array_map(fn ($v) => trim((string) $v), (array) $request->input('credenciales')));

        try {
            if ($nuevas || !$cuenta->exists) $this->ponerCredenciales($cuenta, $nuevas, $request->input('modo') ?: 'pruebas');
        } catch (PasarelaException $e) {
            return $this->error($e->getMessage());
        }

        $cuenta->fill($request->only('activo', 'id_comprobante', 'id_forma_pago', 'id_cuenta_anticipo'));
        $cuenta->created_by ??= $request->user()->id;
        $cuenta->updated_by = $request->user()->id;
        $cuenta->save();

        return response()->json(['success' => true, 'message' => "{$cuenta->nombre} quedó guardado."]);
    }

    public function quitar(Request $request, string $pasarela)
    {
        PasarelaEmpresa::where('id_empresa', $this->empresa($request)->id)->where('pasarela', $pasarela)->delete();

        return response()->json(['success' => true, 'message' => 'Cuenta desconectada.']);
    }

    /** Reintenta el recibo de un pago que no se pudo contabilizar. */
    public function contabilizar(Request $request, int $id, ReciboEnLineaService $recibos)
    {
        $cobro = CobroEnLinea::where('id_empresa', $this->empresa($request)->id)->findOrFail($id);

        return $recibos->contabilizar($cobro)
            ? response()->json(['success' => true, 'message' => 'Recibo creado.'])
            : $this->error($cobro->refresh()->contable_error ?: 'Este pago no se puede contabilizar.');
    }

    private function ponerCredenciales(PasarelaEmpresa $cuenta, array $nuevas, string $modo): void
    {
        $necesarias = self::SECRETOS[$cuenta->pasarela];
        $pegadas = array_intersect_key($nuevas, array_flip($necesarias));

        // Van juntas: la pública de una cuenta con la privada de otra dejaría pagos sin confirmar
        if (count($pegadas) !== count($necesarias) && ($pegadas || !$cuenta->exists)) {
            throw new PasarelaException($cuenta->pasarela === 'wompi'
                ? 'Pega las tres: llave pública, llave privada y secreto de integridad.'
                : 'Pega el Access Token.');
        }

        $credenciales = $pegadas ?: $cuenta->credenciales;

        if ($cuenta->pasarela === 'wompi') {
            if (!empty($nuevas['eventos'])) $credenciales['eventos'] = $nuevas['eventos'];
            $modo = WompiPasarela::modoDeLlaves($credenciales);
        } elseif (!$pegadas) {
            return;
        }

        $cuenta->credenciales = $credenciales;
        $cuenta->modo = $modo;
        if ($pegadas) $cuenta->comercio = $cuenta->cliente()->comprobar() ?: null;
    }

    private function estado(string $id, string $nombre, ?PasarelaEmpresa $c, Empresa $empresa): array
    {
        // La cuenta con la que cobramos la suscripción: sus avisos ya llegan a /api/wompi/webhook, que atiende las dos cosas
        $compartida = $id === 'wompi' && $c && config('services.wompi.public_key') && $c->credenciales['publica'] === config('services.wompi.public_key');

        return [
            'id' => $id,
            'nombre' => $nombre,
            'conectada' => (bool) $c,
            'activo' => $c ? $c->activo : true,
            'prueba' => $c ? $c->esPrueba() : false,
            'comercio' => $c?->comercio,
            'final' => $c ? substr($c->credenciales[$id === 'wompi' ? 'publica' : 'token'], -4) : null,
            'con_eventos' => !empty($c?->credenciales['eventos']),
            'eventos_compartidos' => $compartida,
            'url_eventos' => $id === 'wompi' && !$compartida ? CobroEnLineaService::url("api/pagos/wompi/{$empresa->id}") : null,
            'id_comprobante' => $c?->id_comprobante,
            'id_forma_pago' => $c?->id_forma_pago,
            'id_cuenta_anticipo' => $c?->id_cuenta_anticipo,
        ];
    }

    private function comprobantes()
    {
        return Comprobantes::where('tipo_comprobante', Comprobantes::TIPO_INGRESOS)->orderBy('codigo');
    }

    /** Solo donde entra el dinero: no las que cruzan documentos (cartera, proveedores, anticipos). */
    private function formasPago()
    {
        return FacFormasPago::whereHas('cuenta', fn ($q) => $q->where('auxiliar', 1)->where('exige_documento_referencia', 0))->orderBy('nombre');
    }

    private function anticipos()
    {
        return PlanCuentas::where('auxiliar', 1)
            ->whereHas('tipos_cuenta', fn ($q) => $q->where('id_tipo_cuenta', PlanCuentasTipo::TIPO_CUENTA_ANTICIPO_CLIENTES_XP))
            ->orderBy('cuenta');
    }

    /** Quien cambia estas llaves decide a qué cuenta llega el dinero: exige el permiso de Entorno. */
    private function empresa(Request $request): Empresa
    {
        abort_unless($request->user()->can('entorno read'), 403, 'No tienes permiso para configurar el entorno.');

        return Empresa::where('token_db', $request->user()['has_empresa'])->firstOrFail();
    }

    private function error(string $mensaje, int $estado = 422)
    {
        return response()->json(['success' => false, 'message' => $mensaje], $estado);
    }
}
