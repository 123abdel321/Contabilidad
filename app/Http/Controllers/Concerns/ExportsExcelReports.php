<?php

namespace App\Http\Controllers\Concerns;

use App\Jobs\GenerateExcelReport;
use App\Models\Empresas\Empresa;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

trait ExportsExcelReports
{
    /**
     * Lógica única de exportación asíncrona.
     * exporta_excel: 0 = libre, 1 = generando, 2 = listo.
     *
     * @param class-string $modelClass  Modelo de cabecera (InfAuxiliar, InfBalance, InfCartera...)
     * @param class-string $exportClass Subclase de ReportExport por defecto
     * @param array<string,class-string> $exportMap  Mapa tipo_informe => exportClass (opcional, p.ej. Cartera)
     */
    protected function dispatchExcelReport(
        Request $request,
        string $modelClass,
        string $exportClass,
        string $prefix,
        string $channel,
        string $label,
        array $exportMap = []
    ): JsonResponse {
        try {
            $informe = $modelClass::find($request->get('id'));

            if (!$informe) {
                return response()->json([
                    'success' => false,
                    'data' => [],
                    'message' => 'Informe no encontrado',
                ], Response::HTTP_NOT_FOUND);
            }

            if ($informe->exporta_excel == 1) {
                return response()->json([
                    'success' => true,
                    'url_file' => '',
                    'message' => "Actualmente se esta generando el excel de {$label}",
                ]);
            }

            if ($informe->exporta_excel == 2) {
                return response()->json([
                    'success' => true,
                    'url_file' => $informe->archivo_excel,
                    'message' => '',
                ]);
            }

            // Resolver la clase de export por tipo_informe si hay mapa (Cartera).
            if (!empty($exportMap)) {
                $tipo = $informe->tipo_informe ?? null;
                $exportClass = $exportMap[$tipo] ?? $exportMap['default'] ?? $exportClass;
            }

            $path = "export/{$prefix}_" . uniqid() . '.xlsx';
            $hasEmpresa = $request->user()['has_empresa'];
            $empresa = Empresa::where('token_db', $hasEmpresa)->firstOrFail();

            $informe->exporta_excel = 1;
            $informe->archivo_excel = GenerateExcelReport::BUCKET . $path;
            $informe->save();

            GenerateExcelReport::dispatch(
                $modelClass,
                $informe->id,
                $empresa->id,
                $exportClass,
                $path,
                "{$channel}-{$hasEmpresa}_" . $request->user()->id,
                $label
            );

            return response()->json([
                'success' => true,
                'url_file' => '',
                'message' => 'Se le notificará cuando el informe haya finalizado',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'data' => [],
                'message' => $e->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }
}