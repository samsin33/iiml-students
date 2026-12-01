<?php

namespace App\Services\Analytics;

/**
 * Student-level Pearson correlation between engagement metrics and academic averages.
 *
 * One observation per student (overall average vs. that student's mean attendance or assignment
 * completion over the assessments in scope). Results are descriptive; correlation is not causation.
 */
class CorrelationService
{
    public const CAVEAT = 'Correlation describes a linear association in this dataset only. It does not establish causation: other factors (prior knowledge, health, family circumstances, teaching, assessment design) may influence both measures. Pearson\'s r is also sensitive to outliers.';

    public function __construct(
        private readonly PerformanceDatasetLoader $loader,
        private readonly MetricResolver $metricResolver,
    ) {}

    /**
     * @return array{attendance: array<string, mixed>, assignment: array<string, mixed>, caveat: string}
     */
    public function analyze(AnalyticsFilters $filters): array
    {
        $dataset = $this->loader->load($filters);

        return $this->fromDataset($dataset, $this->metricResolver->load($dataset->studentIds()));
    }

    /**
     * @return array{attendance: array<string, mixed>, assignment: array<string, mixed>, caveat: string}
     */
    public function fromDataset(PerformanceDataset $dataset, ResolvedMetrics $metrics): array
    {
        $assessmentIds = array_keys($dataset->assessments());
        $students = $dataset->students();
        $series = ['attendance' => [], 'assignment' => []];

        foreach ($dataset->studentAverages() as $studentId => $average) {
            $values = [
                'attendance' => $metrics->attendanceAverage($studentId, $assessmentIds),
                'assignment' => $metrics->assignmentAverage($studentId, $assessmentIds),
            ];

            foreach ($values as $metric => $value) {
                if ($value === null) {
                    continue;
                }

                $series[$metric][] = [
                    'student_id' => $studentId,
                    'student_code' => $students[$studentId]['code'],
                    'name' => $students[$studentId]['name'],
                    'class_name' => $students[$studentId]['class_name'],
                    'x' => round($value, 2),
                    'y' => round($average, 2),
                ];
            }
        }

        return [
            'attendance' => $this->correlate('Attendance', $series['attendance']),
            'assignment' => $this->correlate('Assignment completion', $series['assignment']),
            'caveat' => self::CAVEAT,
        ];
    }

    /**
     * @param  list<array{student_id: int, x: float, y: float}>  $points
     * @return array<string, mixed>
     */
    private function correlate(string $label, array $points): array
    {
        $count = count($points);
        $minimum = (int) config('analyzer.correlation.min_sample');
        $coefficient = $count >= $minimum ? StatisticsCalculator::pearson(array_column($points, 'x'), array_column($points, 'y')) : null;

        $result = [
            'label' => $label,
            'n' => $count,
            'min_sample' => $minimum,
            'sufficient' => $coefficient !== null,
            'r' => $coefficient === null ? null : round($coefficient, 3),
            'r_squared' => $coefficient === null ? null : round($coefficient ** 2, 3),
            'direction' => null,
            'strength' => null,
            'points' => $points,
        ];

        if ($coefficient === null) {
            $result['interpretation'] = $count < $minimum
                ? sprintf('Not calculated: %d student(s) have %s data in scope; at least %d are required.', $count, mb_strtolower($label), $minimum)
                : sprintf('Not calculated: %s or academic averages do not vary across students.', mb_strtolower($label));

            return $result;
        }

        $absolute = abs($coefficient);
        $result['strength'] = match (true) {
            $absolute < 0.1 => 'negligible',
            $absolute < 0.3 => 'weak',
            $absolute < 0.5 => 'moderate',
            default => 'strong',
        };
        $result['direction'] = $absolute < 0.1 ? 'none' : ($coefficient > 0 ? 'positive' : 'negative');
        $result['interpretation'] = $result['direction'] === 'none'
            ? sprintf('Negligible linear association between %s and academic average (r = %.2f, n = %d).', mb_strtolower($label), $coefficient, $count)
            : sprintf(
                '%s %s correlation (r = %.2f, r² = %.2f, n = %d): students with higher %s tended to have %s academic averages in this dataset.',
                ucfirst($result['strength']),
                $result['direction'],
                $coefficient,
                $coefficient ** 2,
                $count,
                mb_strtolower($label),
                $coefficient > 0 ? 'higher' : 'lower',
            );

        return $result;
    }
}
