<?php

namespace App\Exports\Support;

use DB;
use Carbon\Carbon;
use App\Models\Empresas\Empresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Http;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Events\BeforeSheet;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;

/**
 * Base única para todos los informes Excel.
 *
 * El hijo SOLO define datos: title, columns, baseQuery, rowStyle, styles, filters.
 * Toda la presentación (header corporativo, filtros, tabla, colores, footer, logos)
 * vive aquí. Cero blades, cero HTML.
 *
 * Header: [logo empresa (col A)] [razón social / título / fecha] [logo PortafolioERP (derecha)]
 *
 * NOTA: la marca de agua NO se incluye en Excel porque PhpSpreadsheet no soporta
 * opacidad en Drawing: la imagen taparía los datos. El watermark real va en PDF.
 */
abstract class ReportExport implements
    FromQuery,
    WithHeadings,
    WithMapping,
    WithCustomStartCell,
    WithColumnWidths,
    WithColumnFormatting,
    WithEvents
{
    use Exportable;

    public const MONEY = '#,##0.00';
    public const DATE  = 'dd/mm/yyyy';
    public const DEFAULT_LOGO = 'https://app.portafolioerp.com/img/logo_contabilidad.png';
    public const LOGO_BUCKET = 'https://porfaolioerpbucket.nyc3.digitaloceanspaces.com';

    /** Texto del footer corporativo (marca blanca de Portafolio ERP). */
    public const FOOTER_BRAND = 'Generado por Portafolio ERP · app.portafolioerp.com';

    /** URL corporativa. */
    public const BRAND_URL = 'https://www.portafolioerp.com';

    /** Ancho mínimo de la columna A para que el logo respire. */
    public const LOGO_COL_WIDTH = 24;

    /** Ancho máximo (px) del logo de PortafolioERP a la derecha. */
    public const BRAND_MAX_W = 190;

    protected Empresa $empresa;

    private int $currentRow = 0;
    /** @var array<int, array{key:string,start:int,end:int}> */
    private array $ranges = [];

    public function __construct(protected int $id, int $empresaId)
    {
        $this->empresa = Empresa::findOrFail($empresaId);
        $this->connectTenant();
    }

    /* ============================================================
     * Contrato del hijo
     * ============================================================ */

    abstract protected function title(): string;
    abstract protected function columns(): array;
    abstract protected function baseQuery(): Builder;

    protected function rowStyle($row): ?string { return null; }
    protected function styles(): array { return []; }
    protected function filters(): array { return []; }

    /**
     * Branding del informe. Por defecto:
     *  - logo: el de la empresa (null si no tiene -> no se dibuja a la izquierda)
     *  - brand_logo: logo de PortafolioERP (derecha)
     *  - footer con FOOTER_BRAND
     *  - usuario actual (si hay contexto de auth)
     */
    protected function branding(): array
    {
        return [
            'logo'       => $this->empresa->logo ?: null,
            'brand_logo' => self::DEFAULT_LOGO,
            'brand_url'  => self::BRAND_URL,
            'brand_text' => "Generado por Portafolio ERP\nwww.portafolioerp.com",
            'footer'     => self::FOOTER_BRAND,
            'usuario'    => optional(auth()->user())->name ?? 'Sistema',
        ];
    }

    /* ============================================================
     * Infraestructura común
     * ============================================================ */

    protected function connectTenant(): void
    {
        config(['database.connections.sam.database' => $this->empresa->token_db]);
        DB::purge('sam');
        DB::reconnect('sam');
    }

    protected function headerRow(): int
    {
        return $this->headerOffset() + count($this->filters());
    }

    /** Override por informe (Auxiliar = 6 para mantener encabezado en fila 7). */
    protected function headerOffset(): int
    {
        return 4;
    }

    public function startCell(): string
    {
        return 'A' . $this->headerRow();
    }

    public function query()
    {
        return $this->baseQuery();
    }

    public function headings(): array
    {
        return array_column($this->columns(), 'header');
    }

    public function map($row): array
    {
        if ($this->currentRow === 0) {
            $this->currentRow = $this->headerRow() + 1;
        }

        $this->trackStyle($this->rowStyle($row));

        return array_map(fn ($col) => $this->cellValue($col, $row), $this->columns());
    }

    private function cellValue(array $col, $row)
    {
        $value = array_key_exists('value', $col)
            ? $col['value']($row)
            : data_get($row, $col['key'] ?? '');

        return match ($col['type'] ?? 'text') {
            'money' => (float) $value,
            'date'  => $this->toExcelDate($value),
            default => $value,
        };
    }

    private function toExcelDate($value): ?float
    {
        if ($value === null || $value === '') return null;
        if ($value instanceof \DateTimeInterface) return Date::PHPToExcel($value);
        return Date::PHPToExcel(Carbon::parse($value));
    }

    private function trackStyle(?string $key): void
    {
        $row = $this->currentRow++;
        if (!$key) return;

        $last = count($this->ranges) - 1;
        if ($last >= 0 && $this->ranges[$last]['key'] === $key && $this->ranges[$last]['end'] === $row - 1) {
            $this->ranges[$last]['end'] = $row;
            return;
        }
        $this->ranges[] = ['key' => $key, 'start' => $row, 'end' => $row];
    }

    private function lastCol(): string
    {
        return Coordinate::stringFromColumnIndex(count($this->columns()));
    }

    public function columnWidths(): array
    {
        $widths = [];
        foreach ($this->columns() as $i => $col) {
            $widths[Coordinate::stringFromColumnIndex($i + 1)] = $col['width'] ?? 18;
        }
        // La columna A aloja el logo: garantizamos un ancho mínimo.
        $widths['A'] = max($widths['A'] ?? 0, self::LOGO_COL_WIDTH);
        return $widths;
    }

    public function columnFormats(): array
    {
        $formats = [];
        foreach ($this->columns() as $i => $col) {
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            $type = $col['type'] ?? 'text';
            if ($type === 'money') $formats[$letter] = self::MONEY;
            if ($type === 'date')  $formats[$letter] = self::DATE;
        }
        return $formats;
    }

    public function registerEvents(): array
    {
        return [
            BeforeSheet::class => fn (BeforeSheet $e) => $this->beforeSheet($e->sheet->getDelegate()),
            AfterSheet::class  => fn (AfterSheet $e)  => $this->afterSheet($e->sheet->getDelegate()),
        ];
    }

    /* ============================================================
     * BeforeSheet: header corporativo
     * ============================================================ */

    private function beforeSheet($sheet): void
    {
        $this->ranges = [];
        $this->currentRow = $this->headerRow() + 1;

        $branding = $this->branding();
        $last     = $this->lastCol();
        $count    = count($this->columns());
        $widths   = $this->columnWidths();

        // Bloque de marca a la derecha (últimas 2 columnas) si hay espacio.
        $hasBrand   = $count >= 4;
        $brandStart = $hasBrand ? Coordinate::stringFromColumnIndex($count - 1) : null;
        $titleEnd   = $hasBrand ? Coordinate::stringFromColumnIndex($count - 2) : $last;

        // --- Fondo del header ---
        $sheet->getStyle("A1:{$last}3")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F7F9FC']],
        ]);

        // Alturas del header.
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->getRowDimension(2)->setRowHeight(22);
        $sheet->getRowDimension(3)->setRowHeight(30);   // fila 3 más alta: 2 líneas de texto de marca
        $boxH = (int) round((28 + 22 + 30) * 96 / 72);  // alto del bloque (logo empresa)

        // --- Logo empresa: SOLO columna A (A1:A3) ---
        $sheet->mergeCells('A1:A3');
        $sheet->getStyle('A1:A3')->applyFromArray([
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'right' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']],
            ],
        ]);

        if (!empty($branding['logo'])) {
            $colPx = $this->colPx((float) $widths['A']);
            $this->drawImage(
                $sheet,
                $branding['logo'],
                'A',
                (int) max(0, 0),
                $colPx - 12,
                $boxH - 12,
                $colPx,
                $boxH,
                true
            );
        }

        // --- Texto corporativo (desde B hasta antes del bloque de marca) ---
        $sheet->mergeCells("B1:{$titleEnd}1");
        $sheet->setCellValue('B1', $this->empresa->razon_social);
        $sheet->getStyle('B1')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 18, 'color' => ['rgb' => '1F2D3D']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);

        $sheet->mergeCells("B2:{$titleEnd}2");
        $sheet->setCellValue('B2', $this->title());
        $sheet->getStyle('B2')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 13, 'color' => ['rgb' => 'C0392B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);

        $sheet->mergeCells("B3:{$titleEnd}3");
        $sheet->setCellValue('B3', 'Fecha generación: ' . Carbon::now()->format('Y-m-d H:i') . '  |  Usuario: ' . ($branding['usuario'] ?? 'Sistema'));
        $sheet->getStyle('B3')->applyFromArray([
            'font'      => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '6B7280']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);

        // --- Marca PortafolioERP a la derecha: logo (filas 1-2) + texto con URL (fila 3) ---
        if ($hasBrand) {
            $logoH = (int) round((28 + 22) * 96 / 72);   // alto de filas 1-2 en px

            $sheet->mergeCells("{$brandStart}1:{$last}2");
            $sheet->mergeCells("{$brandStart}3:{$last}3");

            // Borde izquierdo separador (todo el bloque)
            $sheet->getStyle("{$brandStart}1:{$last}3")->applyFromArray([
                'borders' => [
                    'left' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']],
                ],
            ]);

            // Texto: "Generado por Portafolio ERP" + URL
            $sheet->setCellValue("{$brandStart}3", $branding['brand_text'] ?? "Generado por Portafolio ERP\nwww.portafolioerp.com");
            $sheet->getStyle("{$brandStart}3")->applyFromArray([
                'font'      => ['size' => 8, 'italic' => true, 'color' => ['rgb' => '2980B9']],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_RIGHT,
                    'vertical'   => Alignment::VERTICAL_CENTER,
                    'wrapText'   => true,
                    'indent'     => 1,
                ],
            ]);

            if (!empty($branding['brand_url'])) {
                $sheet->getCell("{$brandStart}3")->getHyperlink()->setUrl($branding['brand_url']);
                $sheet->getCell("{$brandStart}1")->getHyperlink()->setUrl($branding['brand_url']);
            }

            // Logo
            if (!empty($branding['brand_logo'])) {
                $blockPx = $this->colPx((float) $widths[$brandStart]) + $this->colPx((float) $widths[$last]);
                $maxW    = min(self::BRAND_MAX_W, $blockPx - 16);

                $this->drawImage(
                    $sheet,
                    $branding['brand_logo'],
                    $brandStart,
                    0,
                    $maxW,
                    $logoH - 10,
                    $blockPx,
                    $logoH,
                    false,
                    $count - 1,
                    $widths
                );
            }
        }

        // --- Borde inferior sutil del header (gris, sin rojo) ---
        $sheet->getStyle("A3:{$last}3")->applyFromArray([
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
        ]);

        // --- Filtros ---
        foreach ($this->filters() as $i => $line) {
            $row = 4 + $i;
            $sheet->mergeCells("A{$row}:{$last}{$row}");
            $sheet->setCellValue("A{$row}", $this->richFilterLine((string) $line));
            $sheet->getStyle("A{$row}:{$last}{$row}")->applyFromArray([
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EEF3F8']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true, 'indent' => 1],
                'borders'   => ['left' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '2980B9']]],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(20);
        }
    }

    /** Ancho aproximado en píxeles de una columna de Excel. */
    private function colPx(float $width): int
    {
        return (int) round($width * 7 + 5);
    }

    /**
     * Dibuja una imagen proporcional dentro de una caja maxW x maxH.
     *
     * @param bool        $center    true = centrada en el bloque, false = pegada a la derecha
     * @param int|null    $startIdx  índice (1-based) de la columna donde inicia el bloque
     * @param array|null  $widths    anchos por letra de columna (para repartir el offset)
     */
    private function drawImage(
        $sheet,
        string $src,
        string $startLetter,
        int $unused,
        int $maxW,
        int $maxH,
        int $blockPx,
        int $boxH,
        bool $center = true,
        ?int $startIdx = null,
        ?array $widths = null
    ): void {
        try {
            $path = $this->resolveImage($src);
            if (!$path) return;

            $size = @getimagesize($path);
            if (!$size) return;
            [$w, $h] = $size;

            $scale = min($maxW / $w, $maxH / $h, 1);   // nunca agrandar
            $newW  = max(1, (int) round($w * $scale));
            $newH  = max(1, (int) round($h * $scale));

            $margin = 10;
            $x = $center
                ? (int) max(0, ($blockPx - $newW) / 2)
                : (int) max(0, $blockPx - $newW - $margin);
            $y = (int) max(0, ($boxH - $newH) / 2);

            // Si el bloque abarca varias columnas, ubicamos la columna ancla y el offset dentro de ella.
            $letter = $startLetter;
            if ($startIdx !== null && $widths !== null) {
                $idx = $startIdx;
                while (true) {
                    $curLetter = Coordinate::stringFromColumnIndex($idx);
                    $curPx     = $this->colPx((float) ($widths[$curLetter] ?? 18));
                    if ($x < $curPx || !isset($widths[Coordinate::stringFromColumnIndex($idx + 1)])) {
                        $letter = $curLetter;
                        break;
                    }
                    $x -= $curPx;
                    $idx++;
                }
            }

            $drawing = new Drawing();
            $drawing->setName('Logo');
            $drawing->setPath($path);
            $drawing->setResizeProportional(false);
            $drawing->setWidth($newW);
            $drawing->setHeight($newH);
            $drawing->setCoordinates($letter . '1');
            $drawing->setOffsetX($x);
            $drawing->setOffsetY($y);
            $drawing->setWorksheet($sheet);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Devuelve una ruta local para la imagen.
     *  - URL completa (http/https) -> descarga y cachea.
     *  - Ruta relativa (ej. "logos_empresas/xxx.jpg") -> prefija LOGO_BUCKET y descarga.
     *  - Ruta local existente -> la usa tal cual.
     *  - Vacío/null -> null (sin logo).
     */
    private function resolveImage(string $src): ?string
    {
        if ($src === '') {
            return null;
        }

        // 1) Ruta absoluta local existente -> usar tal cual
        if (is_file($src)) {
            return $src;
        }

        // 2) URL completa -> descarga directa
        if (preg_match('#^https?://#i', $src)) {
            return $this->downloadAndCache($src);
        }

        // 3) Ruta relativa -> prefijar bucket de DO Spaces
        $url = rtrim(self::LOGO_BUCKET, '/') . '/' . ltrim($src, '/');
        return $this->downloadAndCache($url);
    }

    /** Descarga una URL y la cachea en storage/app/report-logos. */
    private function downloadAndCache(string $url): ?string
    {
        $dir = storage_path('app/report-logos');
        if (!is_dir($dir)) @mkdir($dir, 0775, true);

        $key    = md5($url);
        $cached = glob($dir . '/' . $key . '.*');
        if ($cached) return $cached[0];

        try {
            $res = Http::timeout(5)->get($url);
            if (!$res->successful()) return null;
        } catch (\Throwable $e) {
            report($e);
            return null;
        }

        $tmp = $dir . '/' . $key . '.tmp';
        file_put_contents($tmp, $res->body());

        $info = @getimagesize($tmp);
        if (!$info) { @unlink($tmp); return null; }

        $final = $dir . '/' . $key . image_type_to_extension($info[2]);
        rename($tmp, $final);

        return $final;
    }

    /* ============================================================
     * AfterSheet: estilos de tabla, colores condicionales, footer
     * ============================================================ */

    private function afterSheet($sheet): void
    {
        $last = $this->lastCol();
        $h = $this->headerRow();
        $highest = $sheet->getHighestRow();

        // --- Encabezado de tabla: bold + centrado + wrap + fill oscuro ---
        $sheet->getStyle("A{$h}:{$last}{$h}")->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F2D3D']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ],
        ]);
        $sheet->getRowDimension($h)->setRowHeight(26);

        // --- Bordes finos a toda la tabla ---
        $sheet->getStyle("A{$h}:{$last}{$highest}")->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        // --- Colores condicionales por rango ---
        $palette = $this->styles();
        foreach ($this->ranges as $r) {
            $def = $palette[$r['key']] ?? null;
            if (!$def) continue;

            $sheet->getStyle("A{$r['start']}:{$last}{$r['end']}")->applyFromArray([
                'font' => [
                    'bold'  => $def['bold'] ?? false,
                    'color' => ['rgb' => $def['color'] ?? '000000'],
                ],
                'fill' => [
                    'fillType'   => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $def['fill']],
                ],
            ]);
        }

        // --- Footer corporativo (última fila) ---
        $branding = $this->branding();
        $footerRow = $highest + 1;
        $sheet->mergeCells("A{$footerRow}:{$last}{$footerRow}");
        $sheet->getCell("A{$footerRow}")->getHyperlink()->setUrl($branding['brand_url'] ?? self::BRAND_URL);
        $sheet->getStyle("A{$footerRow}:{$last}{$footerRow}")->applyFromArray([
            'font'      => ['size' => 9, 'italic' => true, 'color' => ['rgb' => '6B7280']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
        ]);

        // --- Freeze pane + autofiltro ---
        $sheet->freezePane("A" . ($h + 1));
        $sheet->setAutoFilter("A{$h}:{$last}{$h}");
    }

    /**
     * Convierte "FILTROS APLICADOS: Fecha: X | Nit: Y | Cuenta: Z" en texto enriquecido:
     * nombres de filtro en negrita, valores en normal.
     */
    private function richFilterLine(string $line): RichText
    {
        $rich = new RichText();

        $run = function (string $text, bool $bold) use ($rich) {
            if ($text === '') return;
            $r = $rich->createTextRun($text);
            $r->getFont()
                ->setName('Calibri')
                ->setSize(10)
                ->setBold($bold)
                ->setColor(new Color('FF1F2D3D'));
        };

        // Prefijo "FILTROS APLICADOS:" en negrita (si existe)
        $prefix = 'FILTROS APLICADOS:';
        if (stripos($line, $prefix) === 0) {
            $run($prefix . ' ', true);
            $line = ltrim(substr($line, strlen($prefix)));
        }

        $parts = explode(' | ', $line);
        foreach ($parts as $idx => $part) {
            $pos = strpos($part, ':');
            if ($pos === false) {
                $run($part, false);
            } else {
                $run(substr($part, 0, $pos + 1) . ' ', true);          // "Fecha:" en negrita
                $run(ltrim(substr($part, $pos + 1)), false);           // valor normal
            }
            if ($idx < count($parts) - 1) {
                $run('  |  ', false);
            }
        }

        return $rich;
    }
}