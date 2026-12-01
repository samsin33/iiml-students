<?php

namespace App\Services\Analytics;

use App\Services\Settings\SettingsService;

/**
 * Explainable anomaly detection with four clearly separated categories:
 *
 *  1. Statistical outliers — a student's subject average in an assessment compared with peers who took the
 *     same assessment in the same subject (IQR fences; z-score only when the sample is large enough).
 *     An unusually high result is a positive outlier, not a problem.
 *  2. Low performance — benchmark-based (High-severity band); not a statistical judgement.
 *  3. Sudden changes — large changes between consecutive assessments in a subject (improvements or declines).
 *  4. Data quality — inconsistent repeated metrics, missing metrics and incomplete assessment coverage.
 */
class AnomalyDetectionService
{
    private const LIST_LIMIT = 200;

    public function __construct(
        private readonly PerformanceDatasetLoader $loader,
        private readonly MetricResolver $metricResolver,
        private readonly SettingsService $settings,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function detect(AnalyticsFilters $filters): array
    {
        $dataset = $this->loader->load($filters);

        return $this->fromDataset($dataset, $this->metricResolver->load($dataset->studentIds()));
    }

    /**
     * @param  int|null  $studentId  restrict the reported items to one student (peers still include everyone in scope)
     * @return array<string, mixed>
     */
    public function fromDataset(PerformanceDataset $dataset, ResolvedMetrics $metrics, ?int $studentId = null): array
    {
        $parameters = config('analyzer.anomaly');
        $students = $dataset->students();
        $assessments = $dataset->assessments();
        $subjects = $dataset->subjects();
        $points = $this->studentSubjectAssessmentAverages($dataset);

        [$outliers, $skipped, $groupsAnalysed] = $this->peerOutliers($points, $parameters, $students, $assessments, $subjects);
        $lowPerformance = $this->lowPerformance($points, $students, $assessments, $subjects);
        $changes = $this->suddenChanges($points, (float) $parameters['change_threshold'], $students, $assessments, $subjects);
        $dataQuality = $this->dataQuality($dataset, $metrics);

        if ($studentId !== null) {
            $onlyStudent = fn (array $item): bool => ($item['student_id'] ?? null) === $studentId;
            $outliers = array_values(array_filter($outliers, $onlyStudent));
            $lowPerformance = array_values(array_filter($lowPerformance, $onlyStudent));
            $changes = array_values(array_filter($changes, $onlyStudent));
            $dataQuality = array_values(array_filter($dataQuality, $onlyStudent));
        }

        return [
            'parameters' => $parameters + ['low_performance_below' => $this->settings->current()->gapModerateMinimum],
            'summary' => [
                'statistical_outliers' => count($outliers),
                'positive_outliers' => count(array_filter($outliers, fn (array $item): bool => $item['direction'] === 'high')),
                'negative_outliers' => count(array_filter($outliers, fn (array $item): bool => $item['direction'] === 'low')),
                'low_performance' => count($lowPerformance),
                'sudden_improvements' => count(array_filter($changes, fn (array $item): bool => $item['direction'] === 'improvement')),
                'sudden_declines' => count(array_filter($changes, fn (array $item): bool => $item['direction'] === 'decline')),
                'data_quality' => count($dataQuality),
                'peer_groups_analysed' => $groupsAnalysed,
                'peer_groups_skipped' => count($skipped),
            ],
            'statistical_outliers' => array_slice($outliers, 0, self::LIST_LIMIT),
            'low_performance' => array_slice($lowPerformance, 0, self::LIST_LIMIT),
            'sudden_changes' => array_slice($changes, 0, self::LIST_LIMIT),
            'data_quality' => array_slice($dataQuality, 0, self::LIST_LIMIT),
            'skipped_groups' => $skipped,
            'notes' => [
                'A statistical outlier is unusual relative to peers; it is not automatically a negative academic outcome.',
                sprintf(
                    'IQR fences need at least %d peers; z-scores need at least %d because the largest attainable |z| in a sample of n is (n − 1)/√n (e.g. 2.85 for n = 10).',
                    $parameters['min_peer_sample'],
                    $parameters['min_zscore_sample'],
                ),
                'Low performance is benchmark-based and is reported separately from statistical outliers.',
            ],
        ];
    }

    /**
     * @return array<int, array<int, array<int, float>>> assessment_id => subject_id => student_id => average
     */
    private function studentSubjectAssessmentAverages(PerformanceDataset $dataset): array
    {
        $collected = [];

        foreach ($dataset->rows() as $row) {
            $collected[$row['assessment_id']][$row['subject_id']][$row['student_id']][] = $row['percentage'];
        }

        $points = [];

        foreach ($collected as $assessmentId => $subjects) {
            foreach ($subjects as $subjectId => $students) {
                foreach ($students as $studentId => $values) {
                    $points[$assessmentId][$subjectId][$studentId] = array_sum($values) / count($values);
                }
            }
        }

        return $points;
    }

    /**
     * @param  array<int, array<int, array<int, float>>>  $points
     * @param  array<string, int|float>  $parameters
     * @param  array<int, array<string, mixed>>  $students
     * @param  array<int, array<string, mixed>>  $assessments
     * @param  array<int, string>  $subjects
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: int}
     */
    private function peerOutliers(array $points, array $parameters, array $students, array $assessments, array $subjects): array
    {
        $outliers = [];
        $skipped = [];
        $analysed = 0;

        foreach ($points as $assessmentId => $bySubject) {
            foreach ($bySubject as $subjectId => $values) {
                $count = count($values);

                if ($count < $parameters['min_peer_sample']) {
                    $skipped[] = [
                        'assessment' => $assessments[$assessmentId]['label'],
                        'subject' => $subjects[$subjectId],
                        'n' => $count,
                        'reason' => sprintf('Only %d peer result(s); at least %d are needed for outlier detection.', $count, $parameters['min_peer_sample']),
                    ];

                    continue;
                }

                $analysed++;
                $bounds = StatisticsCalculator::iqrBounds($values, (float) $parameters['iqr_multiplier']);
                $mean = StatisticsCalculator::mean($values);
                $median = StatisticsCalculator::median($values);
                $deviation = StatisticsCalculator::standardDeviation($values);
                $useZScore = $count >= $parameters['min_zscore_sample'] && $deviation !== null && $deviation > 0;

                foreach ($values as $studentId => $value) {
                    $outsideFences = $value < $bounds['lower'] || $value > $bounds['upper'];
                    $zScore = $useZScore ? StatisticsCalculator::zScore($value, $mean, $deviation) : null;
                    $extremeZ = $zScore !== null && abs($zScore) >= $parameters['zscore_threshold'];

                    if (! $outsideFences && ! $extremeZ) {
                        continue;
                    }

                    $direction = $value < $median ? 'low' : 'high';
                    $methods = array_values(array_filter([$outsideFences ? 'IQR' : null, $extremeZ ? 'Z-score' : null]));

                    $outliers[] = $this->studentFields($studentId, $students) + [
                        'subject' => $subjects[$subjectId],
                        'assessment' => $assessments[$assessmentId]['label'],
                        'date' => $assessments[$assessmentId]['date'],
                        'percentage' => round($value, 2),
                        'direction' => $direction,
                        'methods' => $methods,
                        'peer_n' => $count,
                        'peer_mean' => round((float) $mean, 2),
                        'peer_median' => round((float) $median, 2),
                        'q1' => round($bounds['q1'], 2),
                        'q3' => round($bounds['q3'], 2),
                        'lower_fence' => round($bounds['lower'], 2),
                        'upper_fence' => round($bounds['upper'], 2),
                        'z_score' => StatisticsCalculator::round($zScore),
                        'interpretation' => $direction === 'low'
                            ? sprintf('Unusually low relative to %d peers (%.1f%% vs. peer median %.1f%%). Review the context before drawing conclusions.', $count, $value, $median)
                            : sprintf('Unusually high relative to %d peers (%.1f%% vs. peer median %.1f%%). A positive outlier, not a negative outcome.', $count, $value, $median),
                    ];
                }
            }
        }

        usort($outliers, fn (array $a, array $b): int => abs($b['percentage'] - $b['peer_median']) <=> abs($a['percentage'] - $a['peer_median']));

        return [$outliers, $skipped, $analysed];
    }

    /**
     * @param  array<int, array<int, array<int, float>>>  $points
     * @param  array<int, array<string, mixed>>  $students
     * @param  array<int, array<string, mixed>>  $assessments
     * @param  array<int, string>  $subjects
     * @return list<array<string, mixed>>
     */
    private function lowPerformance(array $points, array $students, array $assessments, array $subjects): array
    {
        $threshold = $this->settings->current()->gapModerateMinimum;
        $items = [];

        foreach ($points as $assessmentId => $bySubject) {
            foreach ($bySubject as $subjectId => $values) {
                foreach ($values as $studentId => $value) {
                    if ($value >= $threshold) {
                        continue;
                    }

                    $items[] = $this->studentFields($studentId, $students) + [
                        'subject' => $subjects[$subjectId],
                        'assessment' => $assessments[$assessmentId]['label'],
                        'date' => $assessments[$assessmentId]['date'],
                        'percentage' => round($value, 2),
                        'note' => sprintf('Below %.0f%% (High-severity band). Benchmark-based, not a statistical outlier.', $threshold),
                    ];
                }
            }
        }

        usort($items, fn (array $a, array $b): int => $a['percentage'] <=> $b['percentage']);

        return $items;
    }

    /**
     * @param  array<int, array<int, array<int, float>>>  $points
     * @param  array<int, array<string, mixed>>  $students
     * @param  array<int, array<string, mixed>>  $assessments
     * @param  array<int, string>  $subjects
     * @return list<array<string, mixed>>
     */
    private function suddenChanges(array $points, float $threshold, array $students, array $assessments, array $subjects): array
    {
        $series = [];

        foreach (array_keys($assessments) as $assessmentId) {
            foreach ($points[$assessmentId] ?? [] as $subjectId => $values) {
                foreach ($values as $studentId => $value) {
                    $series[$studentId][$subjectId][] = ['assessment_id' => $assessmentId, 'value' => $value];
                }
            }
        }

        $changes = [];

        foreach ($series as $studentId => $bySubject) {
            foreach ($bySubject as $subjectId => $sequence) {
                for ($i = 1; $i < count($sequence); $i++) {
                    $change = $sequence[$i]['value'] - $sequence[$i - 1]['value'];

                    if (abs($change) < $threshold) {
                        continue;
                    }

                    $changes[] = $this->studentFields($studentId, $students) + [
                        'subject' => $subjects[$subjectId],
                        'from_assessment' => $assessments[$sequence[$i - 1]['assessment_id']]['label'],
                        'to_assessment' => $assessments[$sequence[$i]['assessment_id']]['label'],
                        'from_percentage' => round($sequence[$i - 1]['value'], 2),
                        'to_percentage' => round($sequence[$i]['value'], 2),
                        'change' => round($change, 2),
                        'direction' => $change > 0 ? 'improvement' : 'decline',
                        'note' => $change > 0
                            ? sprintf('Sudden improvement of %+.1f pp between consecutive assessments (threshold ±%.0f pp).', $change, $threshold)
                            : sprintf('Sudden decline of %+.1f pp between consecutive assessments (threshold ±%.0f pp).', $change, $threshold),
                    ];
                }
            }
        }

        usort($changes, fn (array $a, array $b): int => abs($b['change']) <=> abs($a['change']));

        return $changes;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function dataQuality(PerformanceDataset $dataset, ResolvedMetrics $metrics): array
    {
        $students = $dataset->students();
        $assessments = $dataset->assessments();
        $assessmentIds = array_keys($assessments);
        $items = [];

        foreach ($metrics->conflicts() as $conflict) {
            if (! isset($students[$conflict['student_id']], $assessments[$conflict['assessment_id']])) {
                continue;
            }

            $items[] = $this->studentFields($conflict['student_id'], $students) + [
                'type' => 'metric_conflict',
                'label' => 'Inconsistent repeated metric',
                'message' => sprintf(
                    'Inconsistent %s values for "%s"; the metric is treated as unavailable for that assessment.',
                    $conflict['metric'] === 'attendance' ? 'attendance' : 'assignment completion',
                    $assessments[$conflict['assessment_id']]['label'],
                ),
            ];
        }

        foreach ($students as $studentId => $student) {
            foreach (['attendance' => 'attendance', 'assignment' => 'assignment completion'] as $metric => $label) {
                $value = $metric === 'attendance'
                    ? $metrics->attendanceAverage($studentId, $assessmentIds)
                    : $metrics->assignmentAverage($studentId, $assessmentIds);

                if ($value === null) {
                    $items[] = $this->studentFields($studentId, $students) + [
                        'type' => 'missing_metric',
                        'label' => 'Missing metric',
                        'message' => sprintf('No usable %s data in scope; risk scoring excludes this factor and re-normalises the weights.', $label),
                    ];
                }
            }
        }

        foreach ($dataset->groupBy('class_id') as $rows) {
            $expected = [];
            $actual = [];

            foreach ($rows as $row) {
                $expected[$row['assessment_id']][$row['topic_id']] = true;
                $actual[$row['student_id']][$row['assessment_id']][$row['topic_id']] = true;
            }

            foreach ($actual as $studentId => $byAssessment) {
                foreach ($expected as $assessmentId => $topics) {
                    $missing = count($topics) - count($byAssessment[$assessmentId] ?? []);

                    if ($missing > 0) {
                        $items[] = $this->studentFields($studentId, $students) + [
                            'type' => 'incomplete_coverage',
                            'label' => 'Incomplete assessment coverage',
                            'message' => sprintf('%d topic result(s) missing for "%s" that classmates have.', $missing, $assessments[$assessmentId]['label']),
                        ];
                    }
                }
            }
        }

        return $items;
    }

    /**
     * @param  array<int, array<string, mixed>>  $students
     * @return array{student_id: int, student_code: string, student_name: string, class_name: string}
     */
    private function studentFields(int $studentId, array $students): array
    {
        return [
            'student_id' => $studentId,
            'student_code' => $students[$studentId]['code'],
            'student_name' => $students[$studentId]['name'],
            'class_name' => $students[$studentId]['class_name'],
        ];
    }
}
