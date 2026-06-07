<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class TenantTemplateDesigner
{
    public function run(): void
    {
        $base = __DIR__.'/../public/import-templates';

        $sourcePath = $base.'/import-users.xlsx';
        if (! file_exists($sourcePath)) {
            throw new RuntimeException("Source template not found: {$sourcePath}");
        }

        $source = IOFactory::load($sourcePath);
        $sourceWs = $source->getSheet(0);

        $sourceHeaderStyle = $this->captureHeaderStyle($sourceWs);

        $targets = [
            $base.'/tenant/import-riders.xlsx' => 'Users Import',
            $base.'/tenant/import-special-trip-requests.xlsx' => 'special-trip-requests',
            $base.'/tenant/import-dynamic-trip-requests.xlsx' => 'dynamic-trip-requests',
        ];

        foreach ($targets as $path => $sheetName) {
            if (! file_exists($path)) {
                continue;
            }

            $ss = IOFactory::load($path);
            $ws = $ss->getSheetByName($sheetName);
            if (! $ws instanceof Worksheet) {
                $available = [];
                foreach ($ss->getWorksheetIterator() as $s) {
                    $available[] = $s->getTitle();
                }

                $ws = $ss->getSheet(0);
                if (! $ws instanceof Worksheet) {
                    continue;
                }

                $availableStr = $available !== [] ? implode(', ', $available) : '(none)';
                echo "Warning: sheet '{$sheetName}' not found in {$path}. Using first sheet '{$ws->getTitle()}'. Available: {$availableStr}\n";

            }

            $this->applyDesign($ws, $sourceHeaderStyle);

            IOFactory::createWriter($ss, 'Xlsx')->save($path);
            echo "Enhanced design: {$path}\n";
        }
    }

    /** @return array{styleArray: array<string,mixed>, rowHeight: ?float} */
    private function captureHeaderStyle(Worksheet $ws): array
    {
        $lastCol = $this->highestHeaderColumnIndex($ws);
        $range = 'A1:'.Coordinate::stringFromColumnIndex($lastCol).'1';

        return [
            'styleArray' => $ws->getStyle($range)->exportArray(),
            'rowHeight' => $ws->getRowDimension(1)->getRowHeight(),
        ];
    }

    /** @param array{styleArray: array<string,mixed>, rowHeight: ?float} $sourceHeaderStyle */
    private function applyDesign(Worksheet $ws, array $sourceHeaderStyle): void
    {
        $lastCol = $this->highestHeaderColumnIndex($ws);
        if ($lastCol <= 0) {
            return;
        }

        $this->applyHeaderStyle($ws, $lastCol, $sourceHeaderStyle);
        $this->applyCommonSheetUX($ws, $lastCol);
        $this->applyColumnSizing($ws, $lastCol);
    }

    /** @param array{styleArray: array<string,mixed>, rowHeight: ?float} $sourceHeaderStyle */
    private function applyHeaderStyle(Worksheet $ws, int $lastCol, array $sourceHeaderStyle): void
    {
        $range = 'A1:'.Coordinate::stringFromColumnIndex($lastCol).'1';

        // Prefer copying the exact style from import-users.xlsx when available.
        $styleArray = $sourceHeaderStyle['styleArray'] ?? [];
        if ($styleArray !== []) {
            $ws->getStyle($range)->applyFromArray($styleArray);
        } else {
            $ws->getStyle($range)->applyFromArray([
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '1F2937'],
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'D1D5DB'],
                    ],
                ],
            ]);
        }

        $rowHeight = $sourceHeaderStyle['rowHeight'] ?? null;
        if ($rowHeight !== null && $rowHeight > 0) {
            $ws->getRowDimension(1)->setRowHeight($rowHeight);
        } else {
            $ws->getRowDimension(1)->setRowHeight(22);
        }
    }

    private function applyCommonSheetUX(Worksheet $ws, int $lastCol): void
    {
        $ws->freezePane('A2');

        $lastColLetter = Coordinate::stringFromColumnIndex($lastCol);
        $ws->setAutoFilter("A1:{$lastColLetter}1");
    }

    private function applyColumnSizing(Worksheet $ws, int $lastCol): void
    {
        // Auto-size tends to be expensive, but these templates are tiny.
        // Keep a sane min width to improve readability.
        for ($c = 1; $c <= $lastCol; $c++) {
            $dim = $ws->getColumnDimension(Coordinate::stringFromColumnIndex($c));
            $dim->setAutoSize(true);
            if ($dim->getWidth() < 14) {
                $dim->setWidth(14);
            }
        }
    }

    private function highestHeaderColumnIndex(Worksheet $ws): int
    {
        $highest = Coordinate::columnIndexFromString($ws->getHighestDataColumn(1));
        $max = 0;

        for ($c = 1; $c <= $highest; $c++) {
            $v = trim((string) $ws->getCell([$c, 1])->getValue());
            if ($v !== '') {
                $max = $c;
            }
        }

        return $max;
    }
}

(new TenantTemplateDesigner)->run();
