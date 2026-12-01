export const lookups = {
    project_name: 'Student Performance & Learning Gap Analyzer',
    institution_name: 'Demo Institution',
    has_data: true,
    classes: [
        { id: 1, name: 'Grade 10-A' },
        { id: 2, name: 'Grade 10-B' },
    ],
    subjects: [
        { id: 1, name: 'Mathematics', topics: [{ id: 1, subject_id: 1, name: 'Algebra' }] },
        { id: 2, name: 'Science', topics: [{ id: 2, subject_id: 2, name: 'Electricity' }] },
    ],
    assessments: [{ id: 1, name: 'Unit Test 1', date: '2026-07-14', label: 'Unit Test 1 (14 Jul 2026)' }],
    date_range: { min: '2026-07-14', max: '2026-10-27' },
    risk_categories: [
        { value: 'low', label: 'Low Risk' },
        { value: 'moderate', label: 'Moderate Risk' },
        { value: 'high', label: 'High Risk' },
    ],
    academic_statuses: [{ value: 'on_track', label: 'On Track' }],
    trends: [{ value: 'improving', label: 'Improving' }],
    gap_severities: [{ value: 'high', label: 'High' }],
    import: {
        max_file_size_kb: 10240,
        max_rows: 20000,
        accepted_extensions: ['csv', 'xlsx'],
        columns: [{ name: 'student_id', required: true, description: 'Unique student identifier.' }],
    },
};

export const dashboard = {
    has_data: true,
    filtered_empty: false,
    benchmark: 70,
    kpis: {
        total_students: 36,
        total_classes: 3,
        total_subjects: 5,
        total_assessments: 4,
        total_results: 1728,
        average_performance: 65.27,
        students_requiring_attention: 12,
        high_risk_students: 2,
        average_attendance: 81.5,
        students_with_attendance: 35,
    },
    charts: {
        performance_distribution: [{ label: '60–69', from: 60, to: 70, count: 18 }],
        subject_averages: [{ subject_id: 1, subject: 'Mathematics', average: 61.4, students: 36, results: 432 }],
        class_comparison: [{ class_id: 1, class: 'Grade 10-A', average: 70, students: 12, subjects: { Mathematics: 66.1 } }],
        assessment_trend: [{ assessment_id: 1, label: 'Unit Test 1', date: '2026-07-14', average: 65.9, by_class: { 'Grade 10-A': 69.1 } }],
        risk_distribution: [
            { category: 'low', label: 'Low Risk', count: 32 },
            { category: 'moderate', label: 'Moderate Risk', count: 2 },
            { category: 'high', label: 'High Risk', count: 2 },
        ],
        attendance_vs_performance: { label: 'Attendance', n: 0, sufficient: false, r: null, points: [], interpretation: 'Not calculated.', threshold: 75 },
        subject_gaps: [{ subject_id: 1, subject: 'Mathematics', low: 46, moderate: 18, high: 17 }],
        subject_ranking: {
            top: [{ subject_id: 3, subject: 'English', average: 70.9, difference_from_benchmark: 0.9 }],
            struggling: [{ subject_id: 2, subject: 'Science', average: 61.3, difference_from_benchmark: -8.7 }],
        },
    },
};

export const studentRow = (overrides = {}) => ({
    id: 12,
    student_code: 'STU1012',
    name: 'Kavya Gupta',
    class: { id: 2, name: 'Grade 10-B' },
    overall_average: 28.49,
    attendance_percentage: 62.75,
    assignment_completion_percentage: 46.25,
    risk_score: 41.34,
    risk_category: 'moderate',
    risk_category_label: 'Moderate Risk',
    risk_incomplete: false,
    academic_status: 'well_below_benchmark',
    academic_status_label: 'Well Below Benchmark',
    trend: 'consistent',
    trend_label: 'Consistent',
    requires_attention: true,
    ...overrides,
});

export const paginated = (data) => ({ data, meta: { current_page: 1, last_page: 1, per_page: 15, total: data.length, from: 1, to: data.length } });

export const factors = [
    { key: 'academic', label: 'Academic performance', status: 'included', value: 28.49, threshold: 70, component_risk: 59.3, nominal_weight: 50, effective_weight: 50, contribution: 29.65, explanation: 'Academic performance of 28.5% is 41.5 pp below the 70% threshold.' },
    { key: 'attendance', label: 'Attendance', status: 'included', value: 62.75, threshold: 75, component_risk: 16.33, nominal_weight: 30, effective_weight: 30, contribution: 4.9, explanation: 'Attendance of 62.8% is 12.3 pp below the 75% threshold.' },
    { key: 'assignment', label: 'Assignment completion', status: 'included', value: 46.25, threshold: 70, component_risk: 33.93, nominal_weight: 20, effective_weight: 20, contribution: 6.79, explanation: 'Assignment completion of 46.3% is 23.8 pp below the 70% threshold.' },
];

export const studentSummary = {
    id: 12,
    student_code: 'STU1012',
    name: 'Kavya Gupta',
    class: { id: 2, name: 'Grade 10-B' },
    snapshot: {
        overall_average: 28.49,
        attendance_percentage: 62.75,
        assignment_completion_percentage: 46.25,
        risk_score: 41.34,
        risk_category: 'moderate',
        risk_category_label: 'Moderate Risk',
        is_incomplete: false,
        factors,
        academic_status: 'well_below_benchmark',
        academic_status_label: 'Well Below Benchmark',
        trend: 'consistent',
        trend_label: 'Consistent',
        trend_change: 0.21,
        requires_attention: true,
        attention_reasons: ['Moderate Risk score of 41.3 (rule-based).', '12 topic(s) with a high-severity learning gap (below 40%).'],
        results_count: 48,
        assessments_count: 4,
        high_gap_count: 12,
    },
    class_average: 58.3,
    difference_from_class: -29.81,
    class_size: 12,
    thresholds: { academic_benchmark: 70, attendance_threshold: 75, assignment_threshold: 70 },
    risk_methodology: {
        label: 'Rule-based academic risk scoring — not a trained predictive machine-learning model.',
        overall: 'Weighted average of the enabled components that have data.',
        components: [{ key: 'academic', label: 'Academic performance', enabled: true, weight: 50, threshold: 70, formula: 'max(0, (70 − overall average) / 70 × 100)' }],
        categories: [
            { category: 'low', label: 'Low Risk', from: 0, to: 30 },
            { category: 'moderate', label: 'Moderate Risk', from: 30, to: 60 },
            { category: 'high', label: 'High Risk', from: 60, to: 100 },
        ],
    },
};

export const studentPerformance = {
    subjects: [{ subject_id: 1, subject: 'Mathematics', average: 25.3, class_average: 54.6, difference_from_class: -29.3, benchmark: 70, gap: 44.7, severity: 'high', trend: 'consistent', trend_label: 'Consistent', total_change: 1.2 }],
    topics: [{ topic_id: 1, subject: 'Mathematics', topic: 'Geometry', average: 23.1, class_average: 54.6, gap: 46.9, severity: 'high', assessments: 4 }],
    overall_series: [{ assessment_id: 1, label: 'Unit Test 1', date: '2026-07-14', average: 29.8, class_average: 59.4 }],
    subject_series: [{ label: 'Unit Test 1', date: '2026-07-14', Mathematics: 25.3 }],
    subject_names: ['Mathematics'],
    trend: { trend: 'consistent', label: 'Consistent', total_change: 0.2, slope: 0.2, explanation: 'Every change between assessments was smaller than 5.0 pp.' },
    history: [{ assessment: 'Unit Test 1', date: '2026-07-14', subject: 'Mathematics', topic: 'Geometry', score: 4.5, max_score: 20, percentage: 22.5 }],
    metrics: [{ assessment: 'Unit Test 1', date: '2026-07-14', attendance: 62, assignment: 45, attendance_conflict: false, assignment_conflict: false }],
    learning_gaps: [{ student_id: 12, topic_id: 1, subject: 'Mathematics', topic: 'Geometry', score_percentage: 23.1, benchmark: 70, class_average: 54.6, gap: 46.9, severity: 'high', severity_label: 'High', evidence: 'Topic average 23.1% across 4 assessment(s); class average 54.6%; benchmark 70%.' }],
    anomalies: { statistical_outliers: [], sudden_changes: [], low_performance: [], data_quality: [] },
    benchmark: 70,
    bands: [],
    caveat: 'Low marks alone do not identify the cause.',
};

export const recommendation = (source = 'gemini') => ({
    data: {
        id: 5,
        scope: 'student',
        scope_label: 'Student recommendations',
        source,
        source_label: source === 'gemini' ? 'Google Gemini (AI-generated suggestions)' : 'Rule-based fallback — not generated by Gemini',
        is_ai_generated: source === 'gemini',
        provider: source === 'gemini' ? 'gemini' : null,
        model: source === 'gemini' ? 'gemini-3.8-flash' : null,
        content: {
            summary: 'The learner averages 28.5% overall.',
            strengths: [],
            learning_gaps: [{ subject: 'Mathematics', topic: 'Geometry', observed_performance: 23.1, severity: 'High', evidence: 'Topic average 23.1%.' }],
            priority_subjects: [{ subject: 'Mathematics', reason: 'Weakest subject.' }],
            recommendations: [{ priority: 'High', subject: 'Mathematics', topic: 'Geometry', action: 'Re-teach angle properties with worked examples.', reason: 'Topic average 23.1% is below the benchmark.', duration: '2 weeks' }],
            practice_activities: [],
            study_plan: [{ day: 1, focus: 'Geometry', activity: 'Review notes.', duration_minutes: 30 }],
            follow_up_assessments: [],
            teacher_summary: 'Focus support on Geometry.',
            limitations: ['Four assessments available.'],
        },
        validation_notes: [],
        disclaimer: source === 'gemini' ? 'AI-generated suggestions (Google Gemini). They require teacher review before any action.' : 'Rule-based fallback generated from database values. It is not Gemini output and requires teacher review.',
        generated_at: '2026-11-20T10:00:00Z',
    },
    meta: { is_stale: false },
});
