<?php

namespace Tests\Support;

use App\Services\Import\DatasetColumns;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Builds dataset rows and in-memory CSV/XLSX uploads for tests.
 */
final class DatasetFactory
{
    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    public static function row(array $overrides = []): array
    {
        return array_merge([
            'student_id' => 'S001',
            'student_name' => 'Asha Rao',
            'class_name' => 'Grade 9-A',
            'subject' => 'Mathematics',
            'topic' => 'Algebra',
            'assessment_name' => 'Unit Test 1',
            'assessment_date' => '2026-07-14',
            'score' => '15',
            'max_score' => '20',
            'attendance_percentage' => '90',
            'assignment_completion_percentage' => '85',
        ], $overrides);
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @param  list<string>|null  $headers
     */
    public static function csv(array $rows, ?array $headers = null): string
    {
        $headers ??= DatasetColumns::all();
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $headers, ',', '"', '');

        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn (string $column): string => (string) ($row[$column] ?? ''), $headers), ',', '"', '');
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return $content;
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @param  list<string>|null  $headers
     */
    public static function csvUpload(array $rows, string $filename = 'dataset.csv', ?array $headers = null): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($filename, self::csv($rows, $headers));
    }

    /**
     * XLSX upload where numbers are numeric cells and dates are Excel serial dates.
     *
     * @param  list<array<string, string>>  $rows
     */
    public static function xlsxUpload(array $rows, string $filename = 'dataset.xlsx'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $headers = DatasetColumns::all();

        foreach ($headers as $index => $header) {
            $sheet->setCellValue([$index + 1, 1], $header);
        }

        foreach (array_values($rows) as $rowIndex => $row) {
            foreach ($headers as $index => $header) {
                $value = $row[$header] ?? '';
                $cell = $sheet->getCell([$index + 1, $rowIndex + 2]);

                if ($header === 'assessment_date' && $value !== '') {
                    $cell->setValue(ExcelDate::stringToExcel($value));
                } elseif ($value !== '' && is_numeric($value)) {
                    $cell->setValue((float) $value);
                } else {
                    $cell->setValueExplicit($value, DataType::TYPE_STRING);
                }
            }
        }

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'test-'.Str::uuid().'.xlsx';
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);

        return new UploadedFile($path, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /**
     * A one-class cohort: every student has one result per subject, topic and assessment.
     *
     * @param  callable(int $student, string $subject, string $topic, int $assessment): float  $percentage  0–100
     * @param  array{class?: string, subjects?: array<string, list<string>>, assessments?: list<array{0: string, 1: string}>, attendance?: callable(int, int): (string|null), assignment?: callable(int, int): (string|null), prefix?: string}  $options
     * @return list<array<string, string>>
     */
    public static function cohort(int $students, callable $percentage, array $options = []): array
    {
        $subjects = $options['subjects'] ?? ['Mathematics' => ['Algebra', 'Geometry'], 'Science' => ['Electricity']];
        $assessments = $options['assessments'] ?? [['Unit Test 1', '2026-07-14'], ['Unit Test 2', '2026-08-18'], ['Unit Test 3', '2026-09-22']];
        $attendance = $options['attendance'] ?? fn (int $student, int $assessment): ?string => '90';
        $assignment = $options['assignment'] ?? fn (int $student, int $assessment): ?string => '85';
        $prefix = $options['prefix'] ?? 'S';
        $rows = [];

        for ($student = 1; $student <= $students; $student++) {
            foreach ($assessments as $assessmentIndex => [$assessmentName, $date]) {
                foreach ($subjects as $subject => $topics) {
                    foreach ($topics as $topic) {
                        $rows[] = self::row([
                            'student_id' => sprintf('%s%03d', $prefix, $student),
                            'student_name' => sprintf('Learner %s%03d', $prefix, $student),
                            'class_name' => $options['class'] ?? 'Grade 9-A',
                            'subject' => $subject,
                            'topic' => $topic,
                            'assessment_name' => $assessmentName,
                            'assessment_date' => $date,
                            'score' => (string) round($percentage($student, $subject, $topic, $assessmentIndex), 2),
                            'max_score' => '100',
                            'attendance_percentage' => (string) ($attendance($student, $assessmentIndex) ?? ''),
                            'assignment_completion_percentage' => (string) ($assignment($student, $assessmentIndex) ?? ''),
                        ]);
                    }
                }
            }
        }

        return $rows;
    }
}
