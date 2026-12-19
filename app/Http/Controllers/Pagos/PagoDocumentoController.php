<?php

namespace App\Http\Controllers\Pagos;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use App\Helpers\EnlaceDocumento;
use App\Helpers\Pasarelas\PasarelaException;
use App\Http\Controllers\Controller;
use App\Http\Services\CobroEnLineaService;
//MODELS
use App\Models\Empresas\Empresa;
use App\Models\Empresas\CobroEnLinea;
use App\Models\Empresas\PasarelaEmpresa;
use App\Models\Sistema\FacVentas;
use App\Models\Sistema\ConRecibos;
use App\Models\Sistema\Comprobantes;
use App\Models\Sistema\VariablesEntorno;
use App\Models\Sistema\DocumentosGeneral;

/**
 * Página pública de una factura: el PDF y lo que debe el cliente, para pagarlo en línea.
 * Se abre desde /documentos-generales-pdf (DocumentoController::showGeneralPdfQr).
 */
class PagoDocumentoController extends Controller
{
    public function __construct(private CobroEnLineaService $cobros)
    {
    }

    /** La página de pago, o null si no hay nada que pagar en línea y se debe mostrar el PDF. */
    public function vista(array $enlace, Empresa $empresa, DocumentosGeneral $documento, Request $request)
    {
        $pasarelas = $this->pasarelas($empresa, $request->boolean('prueba'));
        $venta = $pasarelas->isEmpty() ? null : $this->venta($documento);
        if (!$venta) return null;

        $pendientes = $this->pendientes($venta, $enlace['firmado']);
        if ($pendientes->isEmpty()) return null;

        $deFactura = $this->referencias($venta);
        $code = $request->query('code');

        return response()->view('pages.pago-documento.pago-documento', [
            'empresa' => $empresa,
            'venta' => $venta,
            'cliente' => $enlace['firmado'] ? $venta->cliente->nombre_completo : null,
            'pendientes' => $pendientes->map(fn ($p, $i) => $p + ['orden' => $i, 'actual' => $deFactura->contains($p['documento_referencia'])])
                ->sortByDesc('actual')->values(), // la factura abierta, de primera; 'orden' es en el que se abonan
            'pasarelas' => $pasarelas,
            'prueba' => $request->boolean('prueba'),
            'enProceso' => $enlace['firmado'] ? $this->enProceso($empresa, $venta, $request->boolean('prueba')) : 0,
            'code' => $code,
            'pdf' => url('documentos-generales-pdf') . '?' . http_build_query(['code' => $code, 'pdf' => 1]),
        ])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    /** POST /pago-documento: abre el cobro. Del navegador solo se acepta cuáles documentos y cuánto; los saldos se vuelven a leer. */
    public function pagar(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
            'pasarela' => 'required|in:' . implode(',', array_keys(PasarelaEmpresa::NOMBRES)),
            'documentos' => 'required|array|min:1|max:500',
            'documentos.*' => 'string|max:200',
            'valor' => 'nullable|integer|min:1',
        ], [
            'documentos.*' => 'Elige al menos un documento.',
            'valor.*' => 'Escribe el valor en pesos, sin centavos.',
        ]);

        $enlace = EnlaceDocumento::leer($request->input('code'));
        $empresa = $enlace ? Empresa::find($enlace['has_empresa']) : null;
        if (!$empresa) return $this->error('El enlace no es válido.', 404);

        CobroEnLineaService::usarEmpresa($empresa);

        $documento = self::documento($enlace);
        $venta = $documento ? $this->venta($documento) : null;
        $cuenta = $this->pasarelas($empresa, $request->boolean('prueba'))->firstWhere('pasarela', $request->input('pasarela'));
        if (!$venta || !$cuenta) return $this->error('Este documento ya no se puede pagar en línea.', 404);

        $claves = array_unique($request->input('documentos'));
        $elegidos = $this->pendientes($venta, $enlace['firmado'])->whereIn('clave', $claves)->values();
        if ($elegidos->count() !== count($claves)) return $this->error('Los saldos cambiaron. Vuelve a cargar la página.', 409);

        try {
            $url = $this->cobros->abrir($empresa, $cuenta, $venta->cliente, $elegidos, $request->integer('valor') ?: null, $request->input('code'), $enlace['firmado']);
        } catch (PasarelaException $e) {
            return $this->error($e->getMessage());
        }

        return response()->json(['success' => true, 'url' => $url]);
    }

    /** GET /pago-documento/{codigo}: a donde vuelve el cliente. El regreso no prueba nada: se consulta a la pasarela. */
    public function resultado(Request $request, string $codigo)
    {
        $cobro = $this->actualizado(CobroEnLinea::where('codigo', $codigo)->firstOrFail());

        if ($request->expectsJson()) {
            return response()->json(['estado' => $cobro->estado, 'contable' => $cobro->contable]);
        }

        return response()->view('pages.pago-documento.resultado', [
            'cobro' => $cobro,
            'empresa' => $cobro->empresa,
            'recibo' => $this->enlaceRecibo($cobro),
            'volver' => url('documentos-generales-pdf') . '?' . http_build_query(['code' => $cobro->enlace] + ($cobro->modo === 'pruebas' ? ['prueba' => 1] : [])),
            'pasarela' => PasarelaEmpresa::NOMBRES[$cobro->pasarela],
        ])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    /** POST /api/pagos/wompi/{empresa}: URL de eventos de Wompi de cada empresa. */
    public function avisoWompi(Request $request, int $empresa)
    {
        $cuenta = PasarelaEmpresa::where('id_empresa', $empresa)->where('pasarela', 'wompi')->first();
        if (!$cuenta || empty($cuenta->credenciales['eventos'])) return $this->error('No configurado', 404);
        if (!$cuenta->cliente()->eventoValido($request->json()->all())) return $this->error('Firma inválida', 401);

        // El aviso solo dice qué cobro revisar. Lo que no es nuestro se responde 200 para que Wompi no insista.
        return $this->revisarAviso($empresa, 'wompi', (string) $request->json('data.transaction.reference'));
    }

    /** POST /api/pagos/mercadopago/{empresa}: va en cada cobro. Solo se toma el id; el pago se consulta con el token de la empresa. */
    public function avisoMercadoPago(Request $request, int $empresa)
    {
        $tipo = $request->query('type') ?? $request->query('topic') ?? $request->json('type') ?? 'payment';
        $id = (string) ($request->json('data.id') ?? $request->query('data_id') ?? $request->query('id')); // PHP recibe data.id como data_id
        if ($tipo !== 'payment' || !ctype_digit($id)) return response()->json(['ok' => true]);

        $cuenta = PasarelaEmpresa::where('id_empresa', $empresa)->where('pasarela', 'mercadopago')->first();
        if (!$cuenta) return $this->error('No configurado', 404);

        $pago = $cuenta->cliente()->porId($id); // si Mercado Pago falla: 500 y el aviso se repite
        if (!$pago) return response()->json(['ok' => true]);

        // La búsqueda por referencia tarda en mostrar un pago nuevo: el aprobado se aplica de una vez
        if ($pago['estado'] === 'aprobado') {
            if ($cobro = $this->cobro($empresa, 'mercadopago', $pago['referencia'])) $this->cobros->aplicar($cobro, $pago);
            return response()->json(['ok' => true]);
        }

        return $this->revisarAviso($empresa, 'mercadopago', $pago['referencia']);
    }

    /** El asiento al que apunta el enlace. */
    public static function documento(array $enlace): ?DocumentosGeneral
    {
        return DocumentosGeneral::with('comprobante')
            ->where('id_comprobante', $enlace['id_comprobante'])
            ->whereDate('fecha_manual', Carbon::parse($enlace['fecha_manual'])->format('Y-m-d'))
            ->where('consecutivo', $enlace['consecutivo'])
            ->first();
    }

    private function revisarAviso(int $empresa, string $pasarela, string $referencia)
    {
        if ($cobro = $this->cobro($empresa, $pasarela, $referencia)) $this->cobros->verificar($cobro);

        return response()->json(['ok' => true]);
    }

    private function cobro(int $empresa, string $pasarela, string $referencia): ?CobroEnLinea
    {
        return CobroEnLinea::where('referencia', $referencia)->where('id_empresa', $empresa)->where('pasarela', $pasarela)->first();
    }

    /** Las de prueba solo aparecen agregando &prueba=1: un cliente real no debe creer que pagó. */
    private function pasarelas(Empresa $empresa, bool $prueba): Collection
    {
        return PasarelaEmpresa::where('id_empresa', $empresa->id)
            ->where('activo', true)
            ->where('modo', $prueba ? 'pruebas' : 'produccion')
            ->orderByDesc('pasarela')
            ->get();
    }

    private function venta(DocumentosGeneral $documento): ?FacVentas
    {
        if ((int) $documento->comprobante?->tipo_comprobante !== Comprobantes::TIPO_VENTAS) return null;

        $venta = FacVentas::with('cliente')->find($documento->relation_id);

        return $venta?->cliente ? $venta : null;
    }

    private function referencias(FacVentas $venta): Collection
    {
        return $venta->documentos()->whereNotNull('documento_referencia')->distinct()->pluck('documento_referencia');
    }

    /**
     * Todo lo que debe el cliente. Solo se limita a esta factura cuando mostrar el resto podría revelar deudas de otra persona:
     * enlaces viejos sin firma (se pueden adivinar) y el consumidor final, un NIT que comparten muchos compradores.
     */
    private function pendientes(FacVentas $venta, bool $firmado): Collection
    {
        $pendientes = CobroEnLineaService::pendientes($venta->id_cliente);

        if (($firmado || config('services.pagos.enlaces_viejos_completos')) && !$this->esConsumidorFinal($venta)) return $pendientes;

        return $pendientes->whereIn('documento_referencia', $this->referencias($venta))->values();
    }

    private function esConsumidorFinal(FacVentas $venta): bool
    {
        return preg_match('/^2{8,}$/', (string) $venta->cliente->numero_documento)
            || (int) VariablesEntorno::where('nombre', 'id_cliente_venta_defecto')->value('valor') === (int) $venta->id_cliente;
    }

    /** Lo que ya pagó y el banco no ha confirmado, para que no pague dos veces. */
    private function enProceso(Empresa $empresa, FacVentas $venta, bool $prueba): float
    {
        if ($this->esConsumidorFinal($venta)) return 0;

        return (float) CobroEnLinea::where('id_empresa', $empresa->id)
            ->where('id_nit', $venta->id_cliente)
            ->where('modo', $prueba ? 'pruebas' : 'produccion')
            ->where('created_at', '>', now()->subDays(8))
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('estado', 'pendiente')->whereNotNull('transaccion_id'))
                ->orWhere(fn ($q) => $q->where('estado', 'aprobado')->where('contable', 'pendiente')))
            ->sum('valor');
    }

    /** Consulta a la pasarela como máximo cada 4 segundos por cobro: la página de resultado pregunta varias veces. */
    private function actualizado(CobroEnLinea $cobro): CobroEnLinea
    {
        if (!in_array($cobro->estado, ['pendiente', 'rechazado']) || !Cache::add("cobro-en-linea:{$cobro->id}", 1, 4)) return $cobro;

        try {
            return $this->cobros->verificar($cobro);
        } catch (\Throwable $e) {
            Log::warning('[Cobro en línea] No se pudo consultar', ['cobro' => $cobro->id, 'error' => $e->getMessage()]);
            return $cobro->refresh();
        }
    }

    private function enlaceRecibo(CobroEnLinea $cobro): ?string
    {
        if (!$cobro->id_recibo || !$cobro->empresa) return null;

        CobroEnLineaService::usarEmpresa($cobro->empresa);
        $recibo = ConRecibos::find($cobro->id_recibo);

        return $recibo
            ? url('documentos-generales-pdf') . '?code=' . EnlaceDocumento::generar($cobro->id_empresa, $recibo->id_comprobante, $recibo->consecutivo, $recibo->fecha_manual)
            : null;
    }

    private function error(string $mensaje, int $estado = 422)
    {
        return response()->json(['success' => false, 'message' => $mensaje], $estado);
    }
}
