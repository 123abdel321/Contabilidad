<?php

namespace App\Http\Controllers\Tablas;

use Throwable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\PresupuestoService;
use App\Models\Sistema\Presupuesto;
use App\Models\Sistema\PresupuestoDetalle;

class PresupuestoController extends Controller
{
    protected array $messages = [
        'required' => 'El campo :attribute es requerido.',
        'numeric'  => 'El campo :attribute debe ser un valor numérico.',
        'in'       => 'El campo :attribute es inválido.',
        'boolean'  => 'El campo :attribute debe ser verdadero o falso.',
        'integer'  => 'El campo :attribute debe ser un entero.',
        'exists'   => 'El :attribute es inválido.',
        'min'      => 'El campo :attribute debe ser mayor o igual a :min.',
        'array'    => 'El campo :attribute debe ser un arreglo.',
        'max'      => 'El campo :attribute no puede superar :max elementos.',
    ];

    public function __construct(private PresupuestoService $service)
    {
    }

    public function index()
    {
        return view('pages.tablas.presupuesto.presupuesto-view');
    }

    /**
     * Listado paginado del DataTable.
     */
    public function generate(Request $request)
    {
        try {
            $presupuesto = Presupuesto::where('periodo', $request->get('periodo'))
                ->where('tipo', $request->get('tipo'))
                ->first();

            if (!$presupuesto) {
                return response()->json([
                    'success'              => true,
                    'draw'                 => (int) $request->get('draw', 0),
                    'presupuesto'          => null,
                    'total_presupuesto'    => 0,
                    'totales'              => null,
                    'iTotalRecords'        => 0,
                    'iTotalDisplayRecords' => 0,
                    'data'                 => [],
                ]);
            }

            $search = $request->get('search');
            $search = is_string($search) ? trim($search) : '';

            $query = PresupuestoDetalle::where('id_presupuesto', $presupuesto->id)
                ->when($search !== '', fn ($q) => $q->where(
                    fn ($q) => $q->where('cuenta', 'LIKE', "%{$search}%")
                                 ->orWhere('nombre', 'LIKE', "%{$search}%")
                ));

            $total = (clone $query)->count();

            $data = $query->orderBy('cuenta')->orderBy('id')
                ->skip((int) $request->get('start', 0))
                ->take((int) $request->get('length', 30))
                ->get();

            $totales = $this->totales($presupuesto->id);

            return response()->json([
                'success'              => true,
                'draw'                 => (int) $request->get('draw', 0),
                'presupuesto'          => $presupuesto,
                'total_presupuesto'    => (float) ($totales->presupuesto ?? 0),
                'totales'              => $totales,
                'iTotalRecords'        => $total,
                'iTotalDisplayRecords' => $total,
                'data'                 => $data,
            ]);
        } catch (Throwable $e) {
            return $this->error($e);
        }
    }

    /**
     * Crea el presupuesto y genera la estructura completa.
     */
    public function create(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'periodo' => 'required|integer',
            'tipo'    => ['required', Rule::in(['1', '2'])],
        ], $this->messages);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'data'    => [],
                'message' => $validator->errors(),
            ], 422);
        }

        $existe = Presupuesto::where('periodo', $request->periodo)
            ->where('tipo', $request->tipo)
            ->exists();

        if ($existe) {
            return response()->json([
                'success' => false,
                'data'    => [],
                'message' => ['periodo' => ['Ya existe un presupuesto para ese periodo y tipo.']],
            ], 422);
        }

        try {
            DB::connection('sam')->transaction(function () use ($request) {
                $presupuesto = Presupuesto::create([
                    'periodo'     => $request->periodo,
                    'tipo'        => $request->tipo,
                    'presupuesto' => 0,
                    'created_by'  => $request->user()->id,
                    'updated_by'  => $request->user()->id,
                ]);

                $this->service->generar($presupuesto);
            });

            return response()->json([
                'success' => true,
                'data'    => '',
                'message' => 'Presupuesto generado con exito!',
            ]);
        } catch (Throwable $e) {
            return $this->error($e);
        }
    }

    /**
     * Actualiza una celda (hoja sin agrupar, o padre agrupado).
     */
    public function update(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id'       => 'required|integer',
            'campo'    => ['required', Rule::in(PresupuestoService::CAMPOS)],
            'valor'    => 'required|numeric|min:0',
            'repartir' => 'boolean',
        ], $this->messages);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'data'    => [],
                'message' => $validator->errors(),
            ], 422);
        }

        try {
            $detalle = PresupuestoDetalle::findOrFail($request->id);

            if (!PresupuestoService::esEditable($detalle)) {
                return response()->json([
                    'success' => false,
                    'data'    => [],
                    'message' => 'Esta fila no es editable.',
                ], 422);
            }

            $this->service->actualizarCelda(
                $detalle,
                $request->campo,
                (float) $request->valor,
                $request->boolean('repartir')
            );

            return response()->json([
                'success' => true,
                'data'    => '',
                'message' => 'Presupuesto actualizado con exito!',
            ]);
        } catch (Throwable $e) {
            return $this->error($e);
        }
    }

    /**
     * Actualiza el presupuesto general de la cabecera.
     */
    public function updateValor(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id_presupuesto'    => 'required|exists:sam.presupuestos,id',
            'valor_presupuesto' => 'required|numeric',
        ], $this->messages);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'data'    => [],
                'message' => $validator->errors(),
            ], 422);
        }

        try {
            $presupuesto = Presupuesto::findOrFail($request->id_presupuesto);

            $presupuesto->update([
                'presupuesto' => $request->valor_presupuesto,
                'updated_by'  => $request->user()->id,
            ]);

            $totales = $this->totales($presupuesto->id);

            return response()->json([
                'success'           => true,
                'presupuesto'       => $presupuesto,
                'total_presupuesto' => (float) ($totales->presupuesto ?? 0),
                'totales'           => $totales,
                'message'           => 'Presupuesto actualizado con exito!',
            ]);
        } catch (Throwable $e) {
            return $this->error($e);
        }
    }

    /**
     * Agrupa / desagrupa una cuenta padre.
     */
    public function grupo(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id'       => 'required|integer',
            'es_grupo' => 'required|boolean',
        ], $this->messages);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'data'    => [],
                'message' => $validator->errors(),
            ], 422);
        }

        try {
            $padre = PresupuestoDetalle::where('auxiliar', 0)->findOrFail($request->id);

            $this->service->cambiarGrupo($padre, $request->boolean('es_grupo'));

            return response()->json([
                'success' => true,
                'data'    => '',
                'message' => 'Presupuesto actualizado con exito!',
            ]);
        } catch (Throwable $e) {
            return $this->error($e);
        }
    }

    /**
     * Copia enero a los 12 meses de la fila indicada.
     */
    public function copiar(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|integer',
        ], $this->messages);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'data'    => [],
                'message' => $validator->errors(),
            ], 422);
        }

        try {
            $detalle = PresupuestoDetalle::findOrFail($request->id);

            if (!PresupuestoService::esEditable($detalle)) {
                return response()->json([
                    'success' => false,
                    'data'    => [],
                    'message' => 'Esta fila no es editable.',
                ], 422);
            }

            $this->service->copiarEnero($detalle);

            return response()->json([
                'success' => true,
                'data'    => '',
                'message' => 'Enero copiado a todos los meses.',
            ]);
        } catch (Throwable $e) {
            return $this->error($e);
        }
    }

    /**
     * Aplica muchas celdas de una sola vez (pegado desde Excel).
     */
    public function pegar(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'celdas'         => 'required|array|min:1|max:2000',
            'celdas.*.id'    => 'required|integer',
            'celdas.*.campo' => ['required', Rule::in(PresupuestoService::CAMPOS)],
            'celdas.*.valor' => 'required|numeric|min:0',
            'repartir'       => 'boolean',
        ], $this->messages);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'data'    => [],
                'message' => $validator->errors(),
            ], 422);
        }

        try {
            $resultado = $this->service->actualizarLote(
                $request->celdas,
                $request->boolean('repartir')
            );

            return response()->json([
                'success' => true,
                'data'    => $resultado,
                'message' => "{$resultado['actualizadas']} celdas actualizadas.",
            ]);
        } catch (Throwable $e) {
            return $this->error($e);
        }
    }

    private function totales(int $idPresupuesto): ?PresupuestoDetalle
    {
        // $presupuesto = PresupuestoDetalle::where('id_presupuesto', $idPresupuesto)
        //     ->where('auxiliar', 2)
        //     ->first();
        // dd($idPresupuesto, $presupuesto);
        return PresupuestoDetalle::where('id_presupuesto', $idPresupuesto)
            ->where('auxiliar', 2)
            ->first();
    }

    private function error(Throwable $e)
    {
        report($e);

        return response()->json([
            'success' => false,
            'data'    => [],
            'message' => $e->getMessage(),
        ], 422);
    }
}