<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Adds is_owned column to public/import-templates/import-vehicles.xlsx (after status).
 *
 * Run: php scripts/update_import_vehicles_template_is_owned.php
 */
$targetPath = __DIR__.'/../public/import-templates/import-vehicles.xlsx';

if (! file_exists($targetPath)) {
    fwrite(STDERR, "File not found: {$targetPath}\n");
    exit(1);
}

$spreadsheet = IOFactory::load($targetPath);
$sheet = $spreadsheet->getActiveSheet();

$headerRow = 1;
$insertAt = 'I';
$headers = [];
for ($c = 1; $c <= 50; $c++) {
    $value = $sheet->getCell(Coordinate::stringFromColumnIndex($c).$headerRow)->getValue();
    if ($value === null || $value === '') {
        break;
    }
    $headers[] = (string) $value;
}

if (in_array('is_owned', $headers, true)) {
    echo "Column is_owned already present — no changes.\n";
    exit(0);
}

$statusIndex = array_search('status', $headers, true);
if ($statusIndex === false) {
    fwrite(STDERR, "Could not find status column in template.\n");
    exit(1);
}

$insertColumnIndex = $statusIndex + 2;
$insertColumnLetter = Coordinate::stringFromColumnIndex($insertColumnIndex);

$sheet->insertNewColumnBefore($insertColumnLetter, 1);

$headerCell = $insertColumnLetter.$headerRow;
$sheet->setCellValue($headerCell, 'is_owned');

$optionalFill = 'E2EFDA';
$referenceCell = Coordinate::stringFromColumnIndex(
    array_search('driver_id', $headers, true) !== false
        ? array_search('driver_id', $headers, true) + 1
        : 1
).$headerRow;

$referenceStyle = $sheet->getStyle($referenceCell);
$sheet->duplicateStyle($referenceStyle, $headerCell);

$sheet->getStyle($headerCell)->getFill()
    ->setFillType(Fill::FILL_SOLID)
    ->getStartColor()
    ->setRGB($optionalFill);

$sheet->getStyle($headerCell)->getAlignment()
    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
    ->setVertical(Alignment::VERTICAL_CENTER);

$sheet->getColumnDimension($insertColumnLetter)->setWidth(12);

$comment = $sheet->getComment($headerCell);
$comment->getText()->createTextRun(
    "Optional. Integer:\n  1 = Company-owned (default)\n  0 = Not company-owned\nLeave empty to default to 1."
);
$comment->setWidth('200pt');
$comment->setHeight('80pt');

$highestRow = (int) $sheet->getHighestRow();
for ($row = 2; $row <= $highestRow; $row++) {
    if ($sheet->getCell('A'.$row)->getValue() === null && $sheet->getCell('M'.$row)->getValue() === null) {
        continue;
    }
    $sheet->setCellValue($insertColumnLetter.$row, 1);
}

IOFactory::createWriter($spreadsheet, 'Xlsx')->save($targetPath);

echo "Updated: {$targetPath}\n";
echo "Inserted column {$insertColumnLetter}: is_owned\n";
