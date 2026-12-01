<?php

namespace App\Services\Import;

use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * The bundled datasets in /datasets (template, synthetic sample, invalid test data).
 */
class DatasetLibrary
{
    public const DATASETS = [
        'template' => 'dataset_template.csv',
        'sample' => 'sample_students.csv',
        'invalid' => 'invalid_test_data.csv',
    ];

    public function path(string $dataset): string
    {
        if (! isset(self::DATASETS[$dataset])) {
            throw new InvalidArgumentException(sprintf('Unknown dataset "%s".', $dataset));
        }

        return base_path('datasets/'.self::DATASETS[$dataset]);
    }

    public function filename(string $dataset, string $format): string
    {
        return pathinfo(self::DATASETS[$dataset], PATHINFO_FILENAME).'.'.$format;
    }

    /**
     * Convert a bundled CSV into an XLSX workbook (all cells stored as text so values are not reinterpreted).
     *
     * @return string path to a temporary XLSX file
     */
    public function toXlsx(string $dataset): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Dataset');
        $handle = fopen($this->path($dataset), 'r');
        $rowNumber = 0;

        while (($cells = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $rowNumber++;

            foreach ($cells as $index => $cell) {
                $coordinate = [$index + 1, $rowNumber];
                $isNumeric = $rowNumber > 1 && is_numeric($cell);
                $sheet->getCell($coordinate)->setValueExplicit($isNumeric ? (float) $cell : (string) $cell, $isNumeric ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
        }

        fclose($handle);

        foreach (range(1, max(1, count(DatasetColumns::all()))) as $column) {
            $sheet->getColumnDimensionByColumn($column)->setAutoSize(true);
        }

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dataset-'.Str::uuid().'.xlsx';
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);

        return $path;
    }
}
