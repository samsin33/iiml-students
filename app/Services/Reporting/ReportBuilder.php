<?php

namespace App\Services\Reporting;

use App\Enums\RecommendationScope;
use App\Enums\RecommendationSource;
use App\Enums\RiskCategory;
use App\Models\AiRecommendation;
use App\Models\Assessment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Services\AI\RecommendationService;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\CorrelationService;
use App\Services\Analytics\DashboardService;
use App\Services\Analytics\LearningGapService;
use App\Services\Analytics\PerformanceAnalyticsService;
use App\Services\Analytics\StudentProfileService;
use App\Services\RiskScoring\RiskAnalysisService;
use App\Services\Settings\AnalyzerSettings;
use App\Services\Settings\SettingsService;

/**
 * Assembles report content from the analytics services into a format-independent structure.
 *
 * Every report contains: identity (institution, project, title, generated time), applied filters,
 * KPIs, sections (tables, bar charts, text), rule-based key findings, recommendations with a clear
 * source label, methodology notes, limitations, and one tidy table used for the CSV export.
 */
class ReportBuilder
{
    public const TYPES = [
        'overview' => 'Overall Academic Performance Report',
        'student' => 'Individual Student Report',
        'class' => 'Class Performance Report',
        'subjects' => 'Subject Performance Report',
        'learning-gaps' => 'Learning Gap Report',
        'attention' => 'Students Requiring Attention',
        'risk-analysis' => 'Academic Risk Report',
        'management-summary' => 'AI-Generated Management Summary',
    ];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly DashboardService $dashboard,
        private readonly PerformanceAnalyticsService $performance,
        private readonly LearningGapService $learningGaps,
        private readonly RiskAnalysisService $riskAnalysis,
        private readonly CorrelationService $correlations,
        private readonly StudentProfileService $profiles,
        private readonly RecommendationService $recommendations,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(AnalyticsFilters $filters): array
    {
        $settings = $this->settings->current();
        $dashboard = $this->dashboard->build($filters);
        $subjects = $this->performance->subjects($filters);
        $classes = $this->performance->classes($filters);
        $trends = $this->performance->trends($filters);
        $gaps = $this->learningGaps->analyze($filters, perPage: 1);
        $kpis = $dashboard['kpis'] ?? [];

        $findings = [];

        if ($kpis !== []) {
            $findings[] = sprintf('Average student performance is %s against a benchmark of %s across %d students and %d assessment(s).', $this->percent($kpis['average_performance']), $this->percent($settings->academicBenchmark, 0), $kpis['total_students'], $kpis['total_assessments']);
            $ranked = $subjects['subjects'];
            usort($ranked, fn (array $a, array $b): int => $b['mean'] <=> $a['mean']);

            if (count($ranked) > 1) {
                $weakest = $ranked[count($ranked) - 1];
                $findings[] = sprintf('Strongest subject: %s (%s). Weakest subject: %s (%s, %s pp below the benchmark).', $ranked[0]['subject'], $this->percent($ranked[0]['mean']), $weakest['subject'], $this->percent($weakest['mean']), $this->number($weakest['gap']));
            }

            $findings[] = sprintf('%d student(s) require attention and %d are high risk (rule-based score).', $kpis['students_requiring_attention'], $kpis['high_risk_students']);

            if (($gaps['topic_gaps'][0] ?? null) !== null && $gaps['topic_gaps'][0]['severity'] !== null) {
                $topic = $gaps['topic_gaps'][0];
                $findings[] = sprintf('Weakest topic: %s (%s) at %s, with %s of students below the benchmark.', $topic['topic'], $topic['subject'], $this->percent($topic['average']), $this->percent($topic['percent_below_benchmark']));
            }

            if (count($trends['series']) >= 2) {
                $first = $trends['series'][0];
                $last = $trends['series'][count($trends['series']) - 1];
                $findings[] = sprintf('Average performance moved from %s (%s) to %s (%s). This describes past results and is not a prediction.', $this->percent($first['average']), $first['label'], $this->percent($last['average']), $last['label']);
            }

            $correlation = $dashboard['charts']['attendance_vs_performance'];
            $findings[] = $correlation['interpretation'].($correlation['sufficient'] ? ' Correlation does not establish causation.' : '');
        }

        $topicGaps = array_values(array_filter($gaps['topic_gaps'], fn (array $topic): bool => $topic['severity'] !== null));

        return $this->report('overview', $filters, [
            'kpis' => $this->kpiTiles($kpis),
            'sections' => [
                $this->bars('Subject averages', array_map(fn (array $subject): array => ['label' => $subject['subject'], 'value' => $subject['mean']], $subjects['subjects']), $settings->academicBenchmark),
                $this->bars('Class averages (mean of student averages)', array_map(fn (array $class): array => ['label' => $class['class'], 'value' => $class['stats']['mean']], $classes['classes']), $settings->academicBenchmark),
                $this->table('Assessment trend (chronological)', ['Assessment', 'Date', 'Average %'], array_map(fn (array $point): array => [$point['label'], $point['date'], $this->number($point['average'])], $trends['series'])),
                $this->table('Weakest topics', ['Subject', 'Topic', 'Average %', 'Gap (pp)', 'Severity', '% students below benchmark'], array_map(fn (array $topic): array => [
                    $topic['subject'], $topic['topic'], $this->number($topic['average']), $this->number($topic['gap']), ucfirst((string) $topic['severity']), $this->number($topic['percent_below_benchmark']),
                ], array_slice($topicGaps, 0, 10))),
            ],
            'findings' => $findings,
            'recommendations' => $this->ruleBasedRecommendations(array_map(fn (array $topic): string => sprintf(
                'Prioritise re-teaching of %s (%s): average %s, %s of students below the benchmark.',
                $topic['topic'],
                $topic['subject'],
                $this->percent($topic['average']),
                $this->percent($topic['percent_below_benchmark']),
            ), array_slice($topicGaps, 0, 5))),
            'csv' => $this->overviewCsv($kpis, $subjects['subjects'], $classes['classes'], $trends['series']),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function student(Student $student): array
    {
        $settings = $this->settings->current();
        $summary = $this->profiles->summary($student);
        $performance = $this->profiles->performance($student);
        $snapshot = $summary['snapshot'];
        $latest = $this->recommendations->latest(RecommendationScope::Student, $student->id);

        $findings = [
            sprintf('Overall average %s (class average %s, difference %s pp). Status: %s.', $this->percent($snapshot['overall_average']), $this->percent($summary['class_average']), $this->number($summary['difference_from_class']), $snapshot['academic_status_label']),
            sprintf('Trend: %s. %s', $performance['trend']['label'], $performance['trend']['explanation']),
            sprintf('Rule-based risk score %s (%s)%s.', $this->number($snapshot['risk_score']), $snapshot['risk_category_label'], $snapshot['is_incomplete'] ? ', incomplete because some metrics are unavailable' : ''),
            sprintf('%d topic-level learning gap(s) identified.', count($performance['learning_gaps'])),
        ];

        return $this->report('student', new AnalyticsFilters, [
            'title_suffix' => sprintf('%s (%s)', $student->name, $student->student_code),
            'filters' => [['label' => 'Student', 'value' => sprintf('%s (%s), %s', $student->name, $student->student_code, $summary['class']['name'])]],
            'kpis' => [
                ['label' => 'Overall average', 'value' => $this->percent($snapshot['overall_average'])],
                ['label' => 'Class average', 'value' => $this->percent($summary['class_average'])],
                ['label' => 'Attendance', 'value' => $this->percent($snapshot['attendance_percentage'])],
                ['label' => 'Assignment completion', 'value' => $this->percent($snapshot['assignment_completion_percentage'])],
                ['label' => 'Risk score', 'value' => $this->number($snapshot['risk_score']).' ('.$snapshot['risk_category_label'].')'],
                ['label' => 'Trend', 'value' => $snapshot['trend_label']],
            ],
            'sections' => [
                $this->bars('Subject averages vs. class', array_map(fn (array $subject): array => [
                    'label' => $subject['subject'],
                    'value' => $subject['average'],
                    'secondary' => $subject['class_average'],
                ], $performance['subjects']), $settings->academicBenchmark, 'Teal marker: class average.'),
                $this->table('Assessment history (averages)', ['Assessment', 'Date', 'Student %', 'Class %'], array_map(fn (array $point): array => [$point['label'], $point['date'], $this->number($point['average']), $this->number($point['class_average'])], $performance['overall_series'])),
                $this->table('Learning gaps', ['Subject', 'Topic', 'Score %', 'Class %', 'Gap (pp)', 'Severity'], array_map(fn (array $gap): array => [
                    $gap['subject'], $gap['topic'], $this->number($gap['score_percentage']), $this->number($gap['class_average']), $this->number($gap['gap']), $gap['severity_label'],
                ], $performance['learning_gaps'])),
                $this->table('Risk factors', ['Factor', 'Value', 'Threshold', 'Component risk', 'Weight', 'Contribution'], array_map(fn (array $factor): array => [
                    $factor['label'], $this->percent($factor['value']), $this->percent($factor['threshold'], 0), $this->number($factor['component_risk']), $this->percent($factor['effective_weight']), $this->number($factor['contribution']),
                ], $snapshot['factors'])),
            ],
            'findings' => $findings,
            'recommendations' => $latest === null
                ? $this->ruleBasedRecommendations(array_map(fn (array $gap): string => sprintf('Targeted practice on %s (%s): topic average %s.', $gap['topic'], $gap['subject'], $this->percent($gap['score_percentage'])), array_slice($performance['learning_gaps'], 0, 5)))
                : $this->storedRecommendations($latest),
            'csv' => [
                'headers' => ['Assessment', 'Date', 'Subject', 'Topic', 'Score', 'Max score', 'Percentage'],
                'rows' => array_map(fn (array $row): array => [$row['assessment'], $row['date'], $row['subject'], $row['topic'], $row['score'], $row['max_score'], $row['percentage']], $performance['history']),
            ],
            'filename' => 'student-'.$student->student_code,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schoolClass(SchoolClass $class, AnalyticsFilters $filters): array
    {
        $settings = $this->settings->current();
        $filters = $filters->withClass($class->id);
        $dashboard = $this->dashboard->build($filters);
        $subjects = $this->performance->subjects($filters);
        $risk = $this->riskAnalysis->distribution($filters);
        $latest = $this->recommendations->latest(RecommendationScope::SchoolClass, classId: $class->id);
        $kpis = $dashboard['kpis'] ?? [];

        return $this->report('class', $filters, [
            'title_suffix' => $class->name,
            'kpis' => $this->kpiTiles($kpis),
            'sections' => [
                $this->bars('Subject averages', array_map(fn (array $subject): array => ['label' => $subject['subject'], 'value' => $subject['mean']], $subjects['subjects']), $settings->academicBenchmark),
                $this->table('Students', ['Student ID', 'Name', 'Overall %', 'Attendance %', 'Risk', 'Trend'], array_map(fn (array $student): array => [
                    $student['student_code'], $student['student_name'], $this->number($student['overall_average']), $this->number($student['attendance_percentage']),
                    sprintf('%s (%s)', $this->number($student['risk_score']), RiskCategory::from($student['risk_category'])->label()), ucfirst(str_replace('_', ' ', $student['trend'])),
                ], $risk['students'])),
            ],
            'findings' => $kpis === [] ? [] : [
                sprintf('%s: %d students, average %s (benchmark %s).', $class->name, $kpis['total_students'], $this->percent($kpis['average_performance']), $this->percent($settings->academicBenchmark, 0)),
                sprintf('%d student(s) require attention; %d are high risk.', $kpis['students_requiring_attention'], $kpis['high_risk_students']),
            ],
            'recommendations' => $latest === null ? $this->ruleBasedRecommendations([]) : $this->storedRecommendations($latest),
            'csv' => [
                'headers' => ['Student ID', 'Name', 'Overall %', 'Attendance %', 'Assignment %', 'Risk score', 'Risk category', 'Trend', 'Requires attention'],
                'rows' => array_map(fn (array $student): array => [
                    $student['student_code'], $student['student_name'], $student['overall_average'], $student['attendance_percentage'], $student['assignment_completion_percentage'],
                    $student['risk_score'], RiskCategory::from($student['risk_category'])->label(), $student['trend'], $student['requires_attention'] ? 'Yes' : 'No',
                ], $risk['students']),
            ],
            'filename' => 'class-'.$class->name,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function subjects(AnalyticsFilters $filters): array
    {
        $settings = $this->settings->current();
        $subjects = $this->performance->subjects($filters);
        $rows = [];

        foreach ($subjects['subjects'] as $subject) {
            foreach ($subject['topics'] as $topic) {
                $rows[] = [
                    $subject['subject'], $topic['topic'], $topic['count'], $topic['students'], $topic['mean'], $topic['median'], $topic['std_dev'],
                    $topic['min'], $topic['max'], $topic['students_below_benchmark'], $topic['percent_below_benchmark'], $topic['gap'], ucfirst((string) $topic['severity']),
                ];
            }
        }

        return $this->report('subjects', $filters, [
            'sections' => [
                $this->bars('Subject averages', array_map(fn (array $subject): array => ['label' => $subject['subject'], 'value' => $subject['mean']], $subjects['subjects']), $settings->academicBenchmark),
                $this->table('Subject statistics', ['Subject', 'Mean %', 'Median %', 'Std dev', 'Min %', 'Max %', '% below benchmark'], array_map(fn (array $subject): array => [
                    $subject['subject'], $this->number($subject['mean']), $this->number($subject['median']), $this->number($subject['std_dev']), $this->number($subject['min']), $this->number($subject['max']), $this->number($subject['percent_below_benchmark']),
                ], $subjects['subjects'])),
                $this->table('Topic statistics', ['Subject', 'Topic', 'Mean %', 'Median %', 'Gap (pp)', 'Severity'], array_map(fn (array $row): array => [
                    $row[0], $row[1], $this->number($row[4]), $this->number($row[5]), $this->number($row[11]), $row[12] === '' ? '—' : $row[12],
                ], $rows)),
            ],
            'findings' => array_map(fn (array $subject): string => sprintf('%s: mean %s, median %s; %s of students below the benchmark.', $subject['subject'], $this->percent($subject['mean']), $this->percent($subject['median']), $this->percent($subject['percent_below_benchmark'])), $subjects['subjects']),
            'csv' => [
                'headers' => ['Subject', 'Topic', 'Results', 'Students', 'Mean %', 'Median %', 'Std dev', 'Min %', 'Max %', 'Students below benchmark', '% below benchmark', 'Gap (pp)', 'Severity'],
                'rows' => $rows,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function learningGaps(AnalyticsFilters $filters): array
    {
        $gaps = $this->learningGaps->analyze($filters, perPage: 100000);
        $studentGaps = $gaps['student_gaps']['data'];
        $topicGaps = array_values(array_filter($gaps['topic_gaps'], fn (array $topic): bool => $topic['severity'] !== null));

        return $this->report('learning-gaps', $filters, [
            'kpis' => [
                ['label' => 'Student–topic gaps', 'value' => (string) $gaps['summary']['total_gaps']],
                ['label' => 'High severity', 'value' => (string) $gaps['summary']['by_severity']['high']],
                ['label' => 'Moderate severity', 'value' => (string) $gaps['summary']['by_severity']['moderate']],
                ['label' => 'Low severity', 'value' => (string) $gaps['summary']['by_severity']['low']],
                ['label' => 'Students with gaps', 'value' => sprintf('%d of %d', $gaps['summary']['students_with_gaps'], $gaps['summary']['students_assessed'])],
            ],
            'sections' => [
                $this->table('Topics below the benchmark', ['Subject', 'Topic', 'Average %', 'Gap (pp)', 'Severity', '% students below'], array_map(fn (array $topic): array => [
                    $topic['subject'], $topic['topic'], $this->number($topic['average']), $this->number($topic['gap']), ucfirst((string) $topic['severity']), $this->number($topic['percent_below_benchmark']),
                ], $topicGaps)),
                $this->table('Student learning gaps (most severe first, first 60)', ['Student', 'Class', 'Subject', 'Topic', 'Score %', 'Class %', 'Gap (pp)', 'Severity'], array_map(fn (array $gap): array => [
                    $gap['student_name'].' ('.$gap['student_code'].')', $gap['class_name'], $gap['subject'], $gap['topic'], $this->number($gap['score_percentage']), $this->number($gap['class_average']), $this->number($gap['gap']), $gap['severity_label'],
                ], array_slice($studentGaps, 0, 60))),
            ],
            'findings' => array_values(array_filter([
                sprintf('%d topic(s) of %d are below the %s benchmark on average.', $gaps['summary']['topics_below_benchmark'], $gaps['summary']['topics_assessed'], $this->percent($gaps['benchmark'], 0)),
                $topicGaps === [] ? null : sprintf('Most affected topic: %s (%s) at %s.', $topicGaps[0]['topic'], $topicGaps[0]['subject'], $this->percent($topicGaps[0]['average'])),
                $gaps['caveat'],
            ])),
            'recommendations' => $this->ruleBasedRecommendations(array_map(fn (array $topic): string => sprintf('Plan small-group re-teaching for %s (%s); %s of students are below the benchmark.', $topic['topic'], $topic['subject'], $this->percent($topic['percent_below_benchmark'])), array_slice($topicGaps, 0, 5))),
            'csv' => [
                'headers' => ['Student ID', 'Student name', 'Class', 'Subject', 'Topic', 'Score %', 'Benchmark %', 'Class average %', 'Gap (pp)', 'Severity', 'Evidence'],
                'rows' => array_map(fn (array $gap): array => [
                    $gap['student_code'], $gap['student_name'], $gap['class_name'], $gap['subject'], $gap['topic'], $gap['score_percentage'], $gap['benchmark'], $gap['class_average'], $gap['gap'], $gap['severity_label'], $gap['evidence'],
                ], $studentGaps),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function attention(AnalyticsFilters $filters): array
    {
        $students = array_values(array_filter($this->riskAnalysis->distribution($filters)['students'], fn (array $student): bool => $student['requires_attention']));

        return $this->report('attention', $filters, [
            'kpis' => [['label' => 'Students requiring attention', 'value' => (string) count($students)]],
            'sections' => [
                $this->table('Students requiring attention', ['Student', 'Class', 'Overall %', 'Risk', 'Reasons'], array_map(fn (array $student): array => [
                    $student['student_name'].' ('.$student['student_code'].')', $student['class_name'], $this->number($student['overall_average']),
                    sprintf('%s (%s)', $this->number($student['risk_score']), RiskCategory::from($student['risk_category'])->label()), implode(' ', $student['attention_reasons']),
                ], $students)),
            ],
            'findings' => [
                'A student requires attention when the rule-based risk category is Moderate or High, the performance trend is Declining, or at least one topic is in the High-severity gap band.',
            ],
            'csv' => [
                'headers' => ['Student ID', 'Student name', 'Class', 'Overall %', 'Attendance %', 'Assignment %', 'Risk score', 'Risk category', 'Trend', 'Reasons'],
                'rows' => array_map(fn (array $student): array => [
                    $student['student_code'], $student['student_name'], $student['class_name'], $student['overall_average'], $student['attendance_percentage'], $student['assignment_completion_percentage'],
                    $student['risk_score'], RiskCategory::from($student['risk_category'])->label(), $student['trend'], implode(' ', $student['attention_reasons']),
                ], $students),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function riskAnalysis(AnalyticsFilters $filters): array
    {
        $risk = $this->riskAnalysis->distribution($filters);

        return $this->report('risk-analysis', $filters, [
            'kpis' => array_map(fn (array $category): array => ['label' => $category['label'], 'value' => sprintf('%d (%s)', $category['count'], $this->percent($category['percentage']))], $risk['categories']),
            'sections' => [
                $this->table('Weighting and thresholds', ['Component', 'Enabled', 'Weight', 'Threshold', 'Formula'], array_map(fn (array $component): array => [
                    $component['label'], $component['enabled'] ? 'Yes' : 'No', $this->percent($component['weight'], 0), $this->percent($component['threshold'], 0), $component['formula'],
                ], $risk['methodology']['components'])),
                $this->table('Average contribution by category (points)', ['Category', 'Students', 'Academic', 'Attendance', 'Assignment'], array_map(fn (array $row): array => [
                    $row['label'], $row['students'], $this->number($row['academic']), $this->number($row['attendance']), $this->number($row['assignment']),
                ], $risk['contributions_by_category'])),
                $this->table('Highest risk scores (first 40)', ['Student', 'Class', 'Score', 'Category', 'Academic', 'Attendance', 'Assignment', 'Incomplete'], array_map(fn (array $student): array => [
                    $student['student_name'].' ('.$student['student_code'].')', $student['class_name'], $this->number($student['risk_score']), RiskCategory::from($student['risk_category'])->label(),
                    $this->number($student['academic_risk']), $this->number($student['attendance_risk']), $this->number($student['assignment_risk']), $student['is_incomplete'] ? 'Yes' : 'No',
                ], array_slice($risk['students'], 0, 40))),
            ],
            'findings' => [
                $risk['label'],
                sprintf('%d student score(s) are incomplete because attendance or assignment data is unavailable; those weights were re-normalised.', $risk['incomplete_count']),
                $risk['methodology']['overall'],
            ],
            'csv' => [
                'headers' => ['Student ID', 'Student name', 'Class', 'Overall %', 'Attendance %', 'Assignment %', 'Academic risk', 'Attendance risk', 'Assignment risk', 'Risk score', 'Risk category', 'Incomplete'],
                'rows' => array_map(fn (array $student): array => [
                    $student['student_code'], $student['student_name'], $student['class_name'], $student['overall_average'], $student['attendance_percentage'], $student['assignment_completion_percentage'],
                    $student['academic_risk'], $student['attendance_risk'], $student['assignment_risk'], $student['risk_score'], RiskCategory::from($student['risk_category'])->label(), $student['is_incomplete'] ? 'Yes' : 'No',
                ], $risk['students']),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function managementSummary(): array
    {
        $latest = $this->recommendations->latest(RecommendationScope::Institution);
        $dashboard = $this->dashboard->build(new AnalyticsFilters);
        $content = $latest?->content ?? [];
        $sections = [];

        if ($latest !== null) {
            $sections[] = $this->text('Summary', [$content['summary'], $content['teacher_summary']]);
            $sections[] = $this->table('Subjects needing attention', ['Subject', 'Observed %', 'Reason'], array_map(fn (array $item): array => [$item['subject'], $this->number($item['observed_performance']), $item['reason']], $content['subjects_needing_attention'] ?? []));
            $sections[] = $this->table('Common learning gaps', ['Subject', 'Topic', 'Observed %', 'Severity', 'Evidence'], array_map(fn (array $item): array => [$item['subject'], $item['topic'] ?? '—', $this->number($item['observed_performance']), $item['severity'], $item['evidence']], $content['learning_gaps'] ?? []));
            $sections[] = $this->table('Improving and declining areas', ['Area', 'Direction', 'Evidence'], array_map(fn (array $item): array => [$item['area'], ucfirst($item['direction']), $item['evidence']], $content['trend_observations'] ?? []));
            $sections[] = $this->table('Students for teacher review', ['Student', 'Reason'], array_map(fn (array $item): array => [$item['student_name'].' ('.$item['student_code'].')', $item['reason']], $content['students_for_review'] ?? []));
        } else {
            $sections[] = $this->text('No management summary generated yet', ['Generate an institution-wide insight on the AI Recommendations page (Gemini, or the clearly labelled rule-based fallback), then download this report again.']);
        }

        $csvRows = [];

        foreach ($content['recommendations'] ?? [] as $item) {
            $csvRows[] = ['Recommendation', $item['priority'], $item['action'], $item['reason'], $latest?->source->label()];
        }

        foreach ($content['learning_gaps'] ?? [] as $item) {
            $csvRows[] = ['Learning gap', $item['severity'], trim($item['subject'].' / '.($item['topic'] ?? ''), ' /'), $item['evidence'], $latest?->source->label()];
        }

        return $this->report('management-summary', new AnalyticsFilters, [
            'kpis' => $this->kpiTiles($dashboard['kpis'] ?? []),
            'sections' => $sections,
            'findings' => $latest === null ? [] : array_map(fn (array $item): string => sprintf('%s: %s', $item['subject'], $item['evidence']), $content['strengths'] ?? []),
            'recommendations' => $latest === null ? $this->ruleBasedRecommendations([]) : $this->storedRecommendations($latest),
            'extra_limitations' => $content['limitations'] ?? [],
            'csv' => ['headers' => ['Section', 'Priority / severity', 'Item', 'Detail', 'Source'], 'rows' => $csvRows],
        ]);
    }

    /**
     * @param  array<string, mixed>  $parts
     * @return array<string, mixed>
     */
    private function report(string $type, AnalyticsFilters $filters, array $parts): array
    {
        $settings = $this->settings->current();
        $title = self::TYPES[$type].(isset($parts['title_suffix']) ? ' — '.$parts['title_suffix'] : '');

        return [
            'type' => $type,
            'title' => $title,
            'institution' => $settings->institutionName,
            'project' => config('analyzer.project_name'),
            'generated_at' => now()->format('j M Y, H:i').' UTC',
            'filters' => $parts['filters'] ?? $this->describeFilters($filters),
            'kpis' => $parts['kpis'] ?? [],
            'sections' => array_values(array_filter($parts['sections'] ?? [])),
            'findings' => $parts['findings'] ?? [],
            'recommendations' => $parts['recommendations'] ?? null,
            'methodology' => $this->methodology($settings),
            'limitations' => [...$this->limitations(), ...($parts['extra_limitations'] ?? [])],
            'csv' => $parts['csv'],
            'filename' => $parts['filename'] ?? $type,
        ];
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private function describeFilters(AnalyticsFilters $filters): array
    {
        $described = array_values(array_filter([
            $filters->classId ? ['label' => 'Class', 'value' => (string) SchoolClass::query()->whereKey($filters->classId)->value('name')] : null,
            $filters->subjectId ? ['label' => 'Subject', 'value' => (string) Subject::query()->whereKey($filters->subjectId)->value('name')] : null,
            $filters->assessmentId ? ['label' => 'Assessment', 'value' => (string) Assessment::query()->whereKey($filters->assessmentId)->value('name')] : null,
            $filters->dateFrom ? ['label' => 'From', 'value' => $filters->dateFrom] : null,
            $filters->dateTo ? ['label' => 'To', 'value' => $filters->dateTo] : null,
            $filters->riskCategory ? ['label' => 'Risk category', 'value' => $filters->riskCategory->label()] : null,
        ]));

        return $described === [] ? [['label' => 'Scope', 'value' => 'All imported data']] : $described;
    }

    /**
     * @param  array<string, mixed>  $kpis
     * @return list<array{label: string, value: string}>
     */
    private function kpiTiles(array $kpis): array
    {
        if ($kpis === []) {
            return [];
        }

        return [
            ['label' => 'Students', 'value' => (string) $kpis['total_students']],
            ['label' => 'Classes', 'value' => (string) $kpis['total_classes']],
            ['label' => 'Subjects', 'value' => (string) $kpis['total_subjects']],
            ['label' => 'Assessments', 'value' => (string) $kpis['total_assessments']],
            ['label' => 'Average performance', 'value' => $this->percent($kpis['average_performance'])],
            ['label' => 'Requiring attention', 'value' => (string) $kpis['students_requiring_attention']],
            ['label' => 'High risk', 'value' => (string) $kpis['high_risk_students']],
            ['label' => 'Average attendance', 'value' => $this->percent($kpis['average_attendance'])],
        ];
    }

    /**
     * @param  list<string>  $items
     * @return array{source: string, label: string, items: list<array{priority: string|null, text: string}>}
     */
    private function ruleBasedRecommendations(array $items): array
    {
        return [
            'source' => 'rule_based',
            'label' => 'Rule-based suggestions derived from the analytics (not AI-generated). They require teacher review.',
            'items' => array_map(fn (string $item): array => ['priority' => null, 'text' => $item], $items),
        ];
    }

    /**
     * @return array{source: string, label: string, items: list<array{priority: string|null, text: string}>}
     */
    private function storedRecommendations(AiRecommendation $recommendation): array
    {
        $label = $recommendation->source === RecommendationSource::Gemini
            ? sprintf('AI-generated suggestions (Google Gemini, %s, %s). They require teacher review.', $recommendation->model ?? 'model unknown', $recommendation->generated_at->format('j M Y'))
            : sprintf('Rule-based fallback (not generated by Gemini), %s. Suggestions require teacher review.', $recommendation->generated_at->format('j M Y'));

        return [
            'source' => $recommendation->source->value,
            'label' => $label,
            'items' => array_map(fn (array $item): array => [
                'priority' => $item['priority'],
                'text' => trim($item['action'].' — '.$item['reason'].' ('.$item['duration'].')'),
            ], $recommendation->content['recommendations'] ?? []),
        ];
    }

    /**
     * @return list<string>
     */
    private function methodology(AnalyzerSettings $settings): array
    {
        $weights = $settings->riskComponents;

        return [
            'Score percentage = score ÷ maximum score × 100 for each topic-level result; the original marks are kept unchanged.',
            'Subject, topic and assessment averages are arithmetic means of result percentages. Class averages and the average student performance are means of student averages, so each student counts once.',
            sprintf('Learning-gap severity (benchmark %s): Low %s–%s%%, Moderate %s–%s%%, High below %s%%.', $this->percent($settings->academicBenchmark, 0), $this->number($settings->gapLowMinimum), $this->number($settings->academicBenchmark), $this->number($settings->gapModerateMinimum), $this->number($settings->gapLowMinimum), $this->number($settings->gapModerateMinimum)),
            sprintf('Risk score: rule-based weighted index (academic %s%%, attendance %s%%, assignment %s%%) of normalised shortfalls below thresholds; Low < %s ≤ Moderate < %s ≤ High. It is not a trained predictive model.', $this->number($weights['academic']['weight']), $this->number($weights['attendance']['weight']), $this->number($weights['assignment']['weight']), $this->number($settings->riskModerateMinimum), $this->number($settings->riskHighMinimum)),
            sprintf('Trends classify chronological assessment averages and require at least %d assessments. Correlations use Pearson\'s r with at least %d students.', config('analyzer.trend.min_assessments'), config('analyzer.correlation.min_sample')),
        ];
    }

    /**
     * @return list<string>
     */
    private function limitations(): array
    {
        return [
            'Results describe assessment performance only; they do not explain the reasons for it.',
            'No predictions about future performance are made.',
            'Correlation does not establish causation.',
            'AI-generated content, where included, consists of suggestions that require teacher review.',
        ];
    }

    /**
     * @param  list<array{label: string, value: float|null, secondary?: float|null}>  $items
     * @return array<string, mixed>
     */
    private function bars(string $title, array $items, float $reference, ?string $note = null): array
    {
        return ['type' => 'bars', 'title' => $title, 'items' => $items, 'reference' => $reference, 'note' => $note];
    }

    /**
     * @param  list<string>  $columns
     * @param  list<list<mixed>>  $rows
     * @return array<string, mixed>
     */
    private function table(string $title, array $columns, array $rows): array
    {
        return ['type' => 'table', 'title' => $title, 'columns' => $columns, 'rows' => $rows];
    }

    /**
     * @param  list<string|null>  $paragraphs
     * @return array<string, mixed>
     */
    private function text(string $title, array $paragraphs): array
    {
        return ['type' => 'text', 'title' => $title, 'paragraphs' => array_values(array_filter($paragraphs))];
    }

    /**
     * @param  array<string, mixed>  $kpis
     * @param  list<array<string, mixed>>  $subjects
     * @param  list<array<string, mixed>>  $classes
     * @param  list<array<string, mixed>>  $series
     * @return array{headers: list<string>, rows: list<list<mixed>>}
     */
    private function overviewCsv(array $kpis, array $subjects, array $classes, array $series): array
    {
        $rows = [];

        foreach ($kpis as $metric => $value) {
            $rows[] = ['KPI', 'All', $metric, $value];
        }

        foreach ($subjects as $subject) {
            foreach (['mean', 'median', 'std_dev', 'min', 'max', 'percent_below_benchmark'] as $metric) {
                $rows[] = ['Subject', $subject['subject'], $metric, $subject[$metric]];
            }
        }

        foreach ($classes as $class) {
            foreach (['mean', 'median', 'std_dev', 'min', 'max'] as $metric) {
                $rows[] = ['Class', $class['class'], $metric, $class['stats'][$metric]];
            }
        }

        foreach ($series as $point) {
            $rows[] = ['Assessment', $point['label'].' ('.$point['date'].')', 'average', $point['average']];
        }

        return ['headers' => ['Section', 'Group', 'Metric', 'Value'], 'rows' => $rows];
    }

    private function percent(float|int|null $value, int $decimals = 1): string
    {
        return $value === null ? '—' : number_format((float) $value, $decimals).'%';
    }

    private function number(float|int|null $value): string
    {
        return $value === null ? '—' : number_format((float) $value, 1);
    }
}
