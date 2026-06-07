<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;

final class VerifyTenantTemplateHeaders
{
    public function run(): void
    {
        $files = [
            __DIR__.'/../public/import-templates/tenant/import-riders.xlsx' => ['Users Import'],
            __DIR__.'/../public/import-templates/tenant/import-special-trip-requests.xlsx' => ['special-trip-requests', 'Special Trip Requests'],
            __DIR__.'/../public/import-templates/tenant/import-dynamic-trip-requests.xlsx' => ['dynamic-trip-requests', 'Dynamic Trip Requests'],
        ];

        foreach ($files as $path => $sheetCandidates) {
            $ss = IOFactory::load($path);
            $ws = null;
            foreach ($sheetCandidates as $title) {
                $ws = $ss->getSheetByName($title);
                if ($ws) {
                    break;
                }
            }
            if (! $ws) {
                $ws = $ss->getSheet(0);
            }

            $highest = Coordinate::columnIndexFromString($ws->getHighestDataColumn(1));
            $headers = [];
            for ($c = 1; $c <= $highest; $c++) {
                $v = trim((string) $ws->getCell([$c, 1])->getValue());
                if ($v !== '') {
                    $headers[] = $v;
                }
            }

            $ok = in_array('tenant_contract_id', $headers, true) ? 'OK' : 'MISSING';
            echo basename($path).' ['.$ws->getTitle().']: '.$ok.PHP_EOL;
        }
    }
}

(new VerifyTenantTemplateHeaders)->run();
