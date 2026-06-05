<?php
/**
 * Script temporal: lee un Excel y muestra estructura (hojas, filas, celdas).
 * Uso: php leer_planilla_excel.php "ruta/al/archivo.xlsx"
 */
$path = $argv[1] ?? __DIR__ . '/../Planilla_Juego_Vacia.xlsx';
if (!is_file($path)) {
    $path = 'c:/Users/Win 10/Desktop/Leo/Fadi/Fadi 2026/Planilla_Juego_Vacia.xlsx';
}
if (!is_file($path)) {
    echo "No se encontró el archivo.\n";
    exit(1);
}
require_once __DIR__ . '/vendor/autoload.php';
$spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
$names = $spreadsheet->getSheetNames();
echo "Hojas: " . implode(', ', $names) . "\n\n";
foreach ($names as $idx => $name) {
    $hoja = $spreadsheet->getSheetByName($name);
    $hoja->setTitle($name);
    $highestRow = $hoja->getHighestRow();
    $highestCol = $hoja->getHighestColumn();
    $maxColIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestCol);
    echo "=== Hoja: $name ===\n";
    echo "Dimensiones: $highestRow filas x $highestCol ($maxColIndex columnas)\n\n";
    $rows = min(25, $highestRow);
    for ($r = 1; $r <= $rows; $r++) {
        $row = [];
        for ($c = 1; $c <= $maxColIndex; $c++) {
            $val = $hoja->getCellByColumnAndRow($c, $r)->getValue();
            $row[] = $val === null ? '' : (is_object($val) ? (string)$val : $val);
        }
        echo "Fila $r: " . json_encode($row, JSON_UNESCAPED_UNICODE) . "\n";
    }
    if ($highestRow > 25) echo "... ($highestRow filas total)\n";
    echo "\n";
}
