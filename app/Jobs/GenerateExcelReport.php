<?php

namespace App\Jobs;

use Throwable;
use App\Events\PrivateMessageEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateExcelReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 1800;
    public int $tries = 1;

    /** Bucket público de DigitalOcean Spaces (corregido: portafolio, no porfaolio). */
    // public const BUCKET = 'portafolioerpbucket.nyc3.digitaloceanspaces.com/';
    public const BUCKET = 'porfaolioerpbucket.nyc3.digitaloceanspaces.com/';

    /**
     * @param class-string $modelClass  Modelo de cabecera (InfAuxiliar, InfBalance, InfCartera...)
     * @param class-string $exportClass Subclase de ReportExport
     */
    public function __construct(
        private string $modelClass,
        private int $informeId,
        private int $empresaId,
        private string $exportClass,
        private string $path,
        private string $channel,
        private string $label,
    ) {
    }

    public function handle(): void
    {
        // Genera y sube el archivo a do_spaces.
        (new ($this->exportClass)($this->informeId, $this->empresaId))
            ->store($this->path, 'do_spaces', null, ['visibility' => 'public']);

        // Marca el informe como listo.
        $informe = $this->informe();
        $informe->exporta_excel = 2;
        $informe->save();

        // Notifica al usuario por el canal privado.
        event(new PrivateMessageEvent($this->channel, [
            'tipo' => 'exito',
            'mensaje' => "Excel de {$this->label} generado con exito!",
            'titulo' => 'Excel generado',
            'url_file' => self::BUCKET . $this->path,
            'autoclose' => false,
        ]));
    }

    public function failed(Throwable $e): void
    {
        // En un fallo real la conexión tenant puede no estar disponible,
        // por eso solo reseteamos el flag y reportamos.
        try {
            $informe = $this->informe();
            $informe->exporta_excel = 0;
            $informe->save();
        } catch (Throwable $inner) {
            report($inner);
        }

        report($e);
    }

    private function informe()
    {
        return ($this->modelClass)::findOrFail($this->informeId);
    }
}