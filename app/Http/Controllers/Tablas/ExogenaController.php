<?php

namespace App\Http\Controllers\Tablas;

use Throwable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessInformeExogena;
//MODELS
use App\Models\Empresas\Empresa;
use App\Models\Informes\InfExogena;
use App\Models\Informes\InfExogenaDetalle;
use App\Models\Sistema\ExogenaFormato;
use App\Models\Sistema\ExogenaFormatoColumna;
use App\Models\Sistema\ExogenaFormatoConcepto;

class ExogenaController extends Controller
{
    // Estados de InfExogena (confirmar con el Job): 1 = generando, 2 = finalizado, 3 = error
    private const GENERANDO = 1;

    // Si lleva más de esto "generando", se asume que el Job murió y se permite regenerar
    private const MINUTOS_MAX_GENERANDO = 30;

    public function index()
    {
        return view('pages.contabilidad.exogena.exogena-view');
    }

    private function empresa(Request $request): ?Empresa
    {
        return Empresa::where('token_db', $request->user()['has_empresa'])->first();
    }

    private function error(Throwable $e, int $status = Response::HTTP_UNPROCESSABLE_ENTITY)
    {
        report($e);
        return response()->json(['success' => false, 'data' => [], 'message' => $e->getMessage()], $status);
    }

    /**
     * Lanza la generación del informe.
     */
    public function generate(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'year'        => 'required|integer|digits:4',
            'id_formato'  => 'required|integer|exists:sam.exogena_formatos,id',
            'id_concepto' => [
                'nullable', 'integer',
                Rule::exists('sam.exogena_formato_conceptos', 'id')
                    ->where('id_exogena_formato', $request->get('id_formato')),
            ],
            'id_nit'      => 'nullable|integer',
        ], [
            'required' => 'El campo :attribute es requerido.',
            'integer'  => 'El campo :attribute debe ser un entero.',
            'digits'   => 'El campo :attribute debe tener :digits dígitos.',
            'exists'   => 'El :attribute es inválido o no corresponde al formato elegido.',
        ], [
            'year' => 'año', 'id_formato' => 'formato', 'id_concepto' => 'concepto', 'id_nit' => 'nit',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'data' => [], 'message' => $validator->errors()], 422);
        }

        try {
            $empresa = $this->empresa($request);

            if (!$empresa) {
                return response()->json(['success' => false, 'data' => [], 'message' => 'Empresa no encontrada.'], 422);
            }

            $filtros = [
                'id_empresa'                  => $empresa->id,
                'year'                        => $request->get('year'),
                'id_nit'                      => $request->get('id_nit'),
                'id_exogena_formato'          => $request->get('id_formato'),
                'id_exogena_formato_concepto' => $request->get('id_concepto'),
            ];

            $existente = InfExogena::where($filtros)->first();

            // Ya se está generando (y no está vencido)
            if ($existente
                && (int) $existente->estado === self::GENERANDO
                && $existente->created_at->gt(now()->subMinutes(self::MINUTOS_MAX_GENERANDO))
            ) {
                $segundos = $existente->created_at->diffInSeconds(now());

                return response()->json([
                    'success'    => true,
                    'generando'  => true,
                    'id'         => $existente->id,
                    'time'       => $existente->created_at->format('Y-m-d H:i')
                                    . ' (' . intdiv($segundos, 60) . 'm ' . ($segundos % 60) . 's)',
                    'data'       => '',
                    'message'    => 'Ya se está generando este informe de medios magnéticos.',
                ]);
            }

            $exogena = DB::connection('informes')->transaction(function () use ($existente, $filtros, $request) {
                if ($existente) {
                    InfExogenaDetalle::where('id_exogena', $existente->id)->delete();
                    $existente->delete();
                }

                return InfExogena::create($filtros + [
                    'estado'     => self::GENERANDO,
                    'created_by' => $request->user()->id,
                    'updated_by' => $request->user()->id,
                ]);
            });

            // Se despacha DESPUÉS de confirmar la transacción
            ProcessInformeExogena::dispatch(
                $request->only(['year', 'id_formato', 'id_concepto', 'id_nit']),
                $request->user()->id,
                $empresa->id,
                $exogena->id
            );

            return response()->json([
                'success'   => true,
                'generando' => true,
                'id'        => $exogena->id,
                'time'      => null,
                'data'      => '',
                'message'   => 'Generando informe de medios magnéticos',
            ]);
        } catch (Throwable $e) {
            return $this->error($e);
        }
    }

    /**
     * Estado del informe (para consultar mientras se genera).
     */
    public function estado(Request $request)
    {
        $empresa = $this->empresa($request);

        $exogena = InfExogena::where('id', $request->get('id'))
            ->where('id_empresa', $empresa?->id)
            ->first();

        if (!$exogena) {
            return response()->json(['success' => false, 'message' => 'Informe no encontrado.'], 404);
        }

        return response()->json([
            'success' => true,
            'id'      => $exogena->id,
            'estado'  => (int) $exogena->estado,
        ]);
    }

    /**
     * Datos del informe para el DataTable.
     */
    public function show(Request $request)
    {
        try {
            $empresa = $this->empresa($request);

            $exogena = InfExogena::where('id', $request->get('id'))
                ->where('id_empresa', $empresa?->id)
                ->first();

            if (!$exogena) {
                return response()->json(['success' => false, 'data' => [], 'message' => 'Informe no encontrado.'], 404);
            }

            $formatoData = $this->datosFormato($exogena->id_exogena_formato);

            $nombre = "TRIM(CONCAT_WS(' ', primer_nombre, otros_nombres))";
            $completo = "TRIM(CONCAT_WS(' ', primer_nombre, otros_nombres, primer_apellido, segundo_apellido))";

            $query = InfExogenaDetalle::where('id_exogena', $exogena->id)
                ->select('*',
                    DB::raw("COALESCE(NULLIF(TRIM(razon_social), ''), {$nombre}) AS nombre"),
                    DB::raw("COALESCE(NULLIF(TRIM(razon_social), ''), {$completo}) AS nombre_completo")
                );

            $total = InfExogenaDetalle::where('id_exogena', $exogena->id)->count();

            $data = $query->orderBy('id')
                ->skip((int) $request->get('start', 0))
                ->take((int) $request->get('length', 50))
                ->get();

            return response()->json([
                'success'              => true,
                'draw'                 => (int) $request->get('draw', 0),
                'estado'               => (int) $exogena->estado,
                'iTotalRecords'        => $total,
                'iTotalDisplayRecords' => $total,
                'data'                 => $data,
                'totales'              => InfExogenaDetalle::where('id_exogena', $exogena->id)->orderByDesc('id')->first(),
                'formato_data'         => $formatoData,
                'message'              => 'Informe cargado con éxito!',
            ]);
        } catch (Throwable $e) {
            return $this->error($e);
        }
    }

    private function datosFormato(?int $idFormato): ?array
    {
        if (!$idFormato) return null;

        $formato = ExogenaFormato::with(['columnas' => fn ($q) => $q->orderBy('id')])->find($idFormato);
        if (!$formato) return null;

        $flags = [
            'tipo_documento', 'numero_documento', 'digito_verificacion', 'primer_apellido',
            'segundo_apellido', 'primer_nombre', 'otros_nombres', 'razon_social',
            'direccion', 'departamento', 'municipio', 'pais',
        ];

        $data = ['formato' => $formato->formato];
        foreach ($flags as $f) {
            $data[$f] = (bool) $formato->{$f};
        }

        $data['columnas'] = $formato->columnas
            ->map(fn ($c) => ['id' => $c->id, 'columna' => $c->columna, 'nombre' => $c->nombre])
            ->values()
            ->all();

        return $data;
    }

    public function getFormatoData($id)
    {
        try {
            return response()->json([
                'success' => true,
                'data'    => ExogenaFormato::with('columnas')->findOrFail($id),
                'message' => 'Formato obtenido con éxito',
            ]);
        } catch (Throwable $e) {
            return $this->error($e, 404);
        }
    }

    /* ------------------------------ COMBOS ------------------------------ */

    private function termino(Request $request): string
    {
        return trim((string) ($request->get('q') ?: $request->get('search') ?: ''));
    }

    public function comboFormato(Request $request)
    {
        $q = $this->termino($request);

        return ExogenaFormato::select('id', 'formato', DB::raw('formato AS text'))
            ->when($q !== '', fn ($query) => $query->where('formato', 'LIKE', "%{$q}%"))
            ->orderBy('formato')
            ->paginate(40);
    }

    public function comboFormatoConcepto(Request $request)
    {
        $q = $this->termino($request);

        return ExogenaFormatoConcepto::select('id', 'id_exogena_formato', 'concepto', DB::raw('concepto AS text'))
            ->when($request->get('id_exogena_formato'),
                fn ($query, $v) => $query->where('id_exogena_formato', $v))
            ->when($q !== '', fn ($query) => $query->where('concepto', 'LIKE', "%{$q}%"))
            ->orderBy('concepto')
            ->paginate(40);
    }

    public function comboFormatoColumna(Request $request)
    {
        $q = $this->termino($request);

        return ExogenaFormatoColumna::select('id', 'id_exogena_formato', 'columna', 'nombre', DB::raw('nombre AS text'))
            ->when($request->get('id_exogena_formato'),
                fn ($query, $v) => $query->where('id_exogena_formato', $v))
            ->when($q !== '', fn ($query) => $query->where('nombre', 'LIKE', "%{$q}%"))
            ->orderBy('id')
            ->paginate(40);
    }
}