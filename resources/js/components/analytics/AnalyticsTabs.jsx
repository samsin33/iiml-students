import { Fragment, useState } from 'react';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { Bar, BarChart, CartesianGrid, ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { useApi } from '../../hooks/useApi';
import { useLookups } from '../../hooks/useLookups';
import { analyticsService } from '../../services/analyticsService';
import { colorForEntity, RISK_COLORS } from '../../utils/colors';
import { formatPercent, formatSigned } from '../../utils/format';
import { Badge, SeverityBadge, TrendBadge } from '../common/Badges';
import { Card, CardHeader } from '../common/Card';
import { ChartCard } from '../common/ChartCard';
import { DataTable } from '../common/DataTable';
import { InfoCallout } from '../common/InfoCallout';
import { AsyncContent, EmptyState } from '../common/States';
import { axisProps, benchmarkLineProps, gridProps } from '../charts/chartTheme';
import { ChartTooltip } from '../charts/ChartTooltip';
import { AssessmentTrendChart } from '../dashboard/AssessmentTrendChart';
import { AttendanceScatterChart } from '../dashboard/AttendanceScatterChart';
import { PerformanceDistributionChart } from '../dashboard/PerformanceDistributionChart';
import { DescriptiveStatsTable, StatsSummary } from './DescriptiveStatsTable';

function useAnalytics(fetcher, filters) {
    return useApi((signal) => fetcher(filters, signal), [JSON.stringify(filters)]);
}

function NoResults({ data, children }) {
    return data.has_data === false ? <EmptyState title="No results in this scope" description="Adjust or reset the filters." /> : children;
}

export function OverviewTab({ filters }) {
    const state = useAnalytics(analyticsService.overview, filters);

    return (
        <AsyncContent state={state} loadingLabel="Calculating descriptive statistics…">
            {(data) => (
                <NoResults data={data}>
                    <div className="flex flex-col gap-6">
                        <div className="grid gap-4 lg:grid-cols-2">
                            <StatsSummary title="Student overall averages" stats={data.student_average_stats} note={data.definitions.student_level} />
                            <StatsSummary title="Topic-level result percentages" stats={data.result_stats} note={data.definitions.result_level} />
                        </div>
                        <div className="grid gap-6 xl:grid-cols-2">
                            <PerformanceDistributionChart bins={data.distribution} />
                            <Card>
                                <CardHeader title="Method notes" />
                                <ul className="flex list-disc flex-col gap-2 px-5 py-4 pl-9 text-sm text-slate-600">
                                    {Object.values(data.definitions).map((text) => (
                                        <li key={text}>{text}</li>
                                    ))}
                                </ul>
                            </Card>
                        </div>
                        <Card>
                            <CardHeader title="By assessment (chronological)" />
                            <DescriptiveStatsTable rows={data.by_assessment} nameHeader="Assessment" nameKey="label" />
                        </Card>
                        <Card>
                            <CardHeader title="By subject" />
                            <DescriptiveStatsTable rows={data.by_subject} nameHeader="Subject" />
                        </Card>
                        <Card>
                            <CardHeader title="By class" description="Statistics over student averages in each class." />
                            <DescriptiveStatsTable rows={data.by_class} nameHeader="Class" unitLabel="Students" />
                        </Card>
                        <Card>
                            <CardHeader title="By topic" />
                            <DescriptiveStatsTable rows={data.by_topic} nameHeader="Topic" extraColumns={[{ key: 'subject', header: 'Subject' }]} />
                        </Card>
                    </div>
                </NoResults>
            )}
        </AsyncContent>
    );
}

export function SubjectsTab({ filters }) {
    const state = useAnalytics(analyticsService.subjects, filters);
    const [expanded, setExpanded] = useState({});

    return (
        <AsyncContent state={state} loadingLabel="Analysing subjects and topics…">
            {(data) => (
                <NoResults data={data}>
                    <Card>
                        <CardHeader title="Subject and topic performance" description={`Expand a subject to see its topics. Gap = ${data.benchmark}% benchmark − mean.`} />
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-slate-100 text-sm">
                                <thead className="bg-slate-50/80 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-4 py-2 text-left">Subject / topic</th>
                                        <th className="px-4 py-2 text-right">Mean</th>
                                        <th className="px-4 py-2 text-right">Median</th>
                                        <th className="px-4 py-2 text-right">Std dev</th>
                                        <th className="px-4 py-2 text-right">Students below benchmark</th>
                                        <th className="px-4 py-2 text-left">Severity</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {data.subjects.map((subject) => (
                                        <Fragment key={subject.subject_id}>
                                            <tr className="bg-white hover:bg-slate-50/60">
                                                <td className="px-4 py-2.5">
                                                    <button
                                                        type="button"
                                                        onClick={() => setExpanded((current) => ({ ...current, [subject.subject_id]: !current[subject.subject_id] }))}
                                                        aria-expanded={Boolean(expanded[subject.subject_id])}
                                                        className="inline-flex items-center gap-1.5 font-semibold text-slate-900"
                                                    >
                                                        {expanded[subject.subject_id] ? <ChevronDown className="size-4" aria-hidden="true" /> : <ChevronRight className="size-4" aria-hidden="true" />}
                                                        {subject.subject}
                                                    </button>
                                                </td>
                                                <td className="px-4 py-2.5 text-right tabular-nums">{formatPercent(subject.mean)}</td>
                                                <td className="px-4 py-2.5 text-right tabular-nums">{formatPercent(subject.median)}</td>
                                                <td className="px-4 py-2.5 text-right tabular-nums">{subject.std_dev ?? '—'}</td>
                                                <td className="px-4 py-2.5 text-right tabular-nums">
                                                    {subject.students_below_benchmark} / {subject.students} ({subject.percent_below_benchmark}%)
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    <SeverityBadge severity={subject.severity} />
                                                </td>
                                            </tr>
                                            {expanded[subject.subject_id]
                                                ? subject.topics.map((topic) => (
                                                      <tr key={topic.topic_id} className="bg-slate-50/50">
                                                          <td className="py-2 pr-4 pl-11 text-slate-700">{topic.topic}</td>
                                                          <td className="px-4 py-2 text-right tabular-nums">{formatPercent(topic.mean)}</td>
                                                          <td className="px-4 py-2 text-right tabular-nums">{formatPercent(topic.median)}</td>
                                                          <td className="px-4 py-2 text-right tabular-nums">{topic.std_dev ?? '—'}</td>
                                                          <td className="px-4 py-2 text-right tabular-nums">
                                                              {topic.students_below_benchmark} / {topic.students} ({topic.percent_below_benchmark}%)
                                                          </td>
                                                          <td className="px-4 py-2">
                                                              <SeverityBadge severity={topic.severity} />
                                                          </td>
                                                      </tr>
                                                  ))
                                                : null}
                                        </Fragment>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                </NoResults>
            )}
        </AsyncContent>
    );
}

export function ClassesTab({ filters }) {
    const state = useAnalytics(analyticsService.classes, filters);
    const { subjectNames } = useLookups();

    return (
        <AsyncContent state={state} loadingLabel="Comparing classes…">
            {(data) => (
                <NoResults data={data}>
                    <div className="flex flex-col gap-6">
                        <ChartCard
                            title="Class × subject averages"
                            description="Mean result percentage for each subject within each class."
                            height={320}
                            legend={data.subjects.map((name) => ({ label: name, color: colorForEntity(name, subjectNames) }))}
                            table={{
                                columns: [{ key: 'class', header: 'Class' }, ...data.subjects.map((name) => ({ key: name, header: name, align: 'right', render: (row) => formatPercent(row.subject_averages[name]) }))],
                                rows: data.classes,
                            }}
                        >
                            <ResponsiveContainer width="100%" height="100%">
                                <BarChart data={data.classes.map((item) => ({ class: item.class, ...item.subject_averages }))} margin={{ top: 8, right: 8, bottom: 0, left: -16 }} barGap={2}>
                                    <CartesianGrid {...gridProps} vertical={false} />
                                    <XAxis dataKey="class" {...axisProps} />
                                    <YAxis domain={[0, 100]} {...axisProps} tickFormatter={(value) => `${value}%`} />
                                    <Tooltip cursor={{ fill: 'rgba(42,120,214,0.06)' }} content={<ChartTooltip />} />
                                    <ReferenceLine y={data.benchmark} {...benchmarkLineProps} />
                                    {data.subjects.map((name) => (
                                        <Bar isAnimationActive={false} key={name} dataKey={name} name={name} fill={colorForEntity(name, subjectNames)} radius={[4, 4, 0, 0]} maxBarSize={16} />
                                    ))}
                                </BarChart>
                            </ResponsiveContainer>
                        </ChartCard>
                        <Card>
                            <CardHeader title="Class statistics" description="Statistics over student averages; risk counts from the rule-based score." />
                            <DataTable
                                rowKey="class_id"
                                rows={data.classes}
                                columns={[
                                    { key: 'class', header: 'Class', className: 'font-medium text-slate-900' },
                                    { key: 'students', header: 'Students', align: 'right' },
                                    { key: 'mean', header: 'Mean', align: 'right', render: (row) => formatPercent(row.stats.mean) },
                                    { key: 'median', header: 'Median', align: 'right', render: (row) => formatPercent(row.stats.median) },
                                    { key: 'sd', header: 'Std dev', align: 'right', render: (row) => row.stats.std_dev ?? '—' },
                                    {
                                        key: 'risk',
                                        header: 'Risk (L / M / H)',
                                        render: (row) => (
                                            <span className="inline-flex items-center gap-2 text-xs">
                                                {['low', 'moderate', 'high'].map((key) => (
                                                    <span key={key} className="inline-flex items-center gap-1">
                                                        <span className="size-2 rounded-full" style={{ backgroundColor: RISK_COLORS[key] }} aria-hidden="true" />
                                                        {row.risk[key]}
                                                    </span>
                                                ))}
                                            </span>
                                        ),
                                    },
                                    { key: 'attention', header: 'Requiring attention', align: 'right', render: (row) => row.requiring_attention },
                                ]}
                            />
                        </Card>
                    </div>
                </NoResults>
            )}
        </AsyncContent>
    );
}

export function TrendsTab({ filters }) {
    const state = useAnalytics(analyticsService.trends, filters);

    return (
        <AsyncContent state={state} loadingLabel="Classifying trends…">
            {(data) => (
                <NoResults data={data}>
                    <div className="flex flex-col gap-6">
                        <InfoCallout tone="method" title="How trends are classified">
                            Using chronological assessment averages (at least {data.parameters.min_assessments}): Improving when no step falls more than {data.parameters.tolerance} pp and the total rise is at least {data.parameters.change_threshold} pp;
                            Declining is the mirror image; Consistent when every step is under {data.parameters.change_threshold} pp; otherwise Fluctuating. {data.note}
                        </InfoCallout>
                        <div className="grid gap-6 xl:grid-cols-2">
                            <AssessmentTrendChart points={data.series} benchmark={data.benchmark} groupKey="by_subject" title="Assessment trend by subject" description="Average per assessment for each subject." />
                            <AssessmentTrendChart points={data.series} benchmark={data.benchmark} groupKey="by_class" title="Assessment trend by class" />
                        </div>
                        <Card>
                            <CardHeader title="Student trend classification" />
                            <div className="grid grid-cols-2 gap-3 px-5 py-4 sm:grid-cols-5">
                                {data.distribution.map((item) => (
                                    <div key={item.trend} className="rounded-lg bg-slate-50 p-3">
                                        <TrendBadge trend={item.trend} />
                                        <p className="mt-2 text-xl font-semibold text-slate-900">{item.count}</p>
                                    </div>
                                ))}
                            </div>
                        </Card>
                        <div className="grid gap-6 xl:grid-cols-2">
                            {[
                                ['Most improved students', data.improving_students],
                                ['Most declined students', data.declining_students],
                            ].map(([title, rows]) => (
                                <Card key={title}>
                                    <CardHeader title={title} />
                                    <DataTable
                                        dense
                                        rowKey="student_id"
                                        rows={rows}
                                        empty="None in this scope."
                                        columns={[
                                            { key: 'name', header: 'Student', className: 'font-medium text-slate-900' },
                                            { key: 'class_name', header: 'Class' },
                                            { key: 'first_average', header: 'First', align: 'right', render: (row) => formatPercent(row.first_average) },
                                            { key: 'latest_average', header: 'Latest', align: 'right', render: (row) => formatPercent(row.latest_average) },
                                            { key: 'total_change', header: 'Change', align: 'right', render: (row) => formatSigned(row.total_change) },
                                        ]}
                                    />
                                </Card>
                            ))}
                        </div>
                        <Card>
                            <CardHeader title="Improving and declining areas (class × subject)" description="Sorted from the largest decline to the largest improvement." />
                            <DataTable
                                dense
                                rowKey={(row) => `${row.class}-${row.subject}`}
                                rows={data.areas}
                                columns={[
                                    { key: 'class', header: 'Class' },
                                    { key: 'subject', header: 'Subject' },
                                    { key: 'trend', header: 'Trend', render: (row) => <TrendBadge trend={row.trend} /> },
                                    { key: 'first_average', header: 'First', align: 'right', render: (row) => formatPercent(row.first_average) },
                                    { key: 'latest_average', header: 'Latest', align: 'right', render: (row) => formatPercent(row.latest_average) },
                                    { key: 'total_change', header: 'Change', align: 'right', render: (row) => formatSigned(row.total_change) },
                                ]}
                            />
                        </Card>
                    </div>
                </NoResults>
            )}
        </AsyncContent>
    );
}

const ANOMALY_SECTIONS = [
    {
        key: 'statistical_outliers',
        title: 'Statistical outliers (peer comparison)',
        description: 'Same assessment and subject. Unusually high results are positive outliers, not problems.',
        columns: [
            { key: 'student_name', header: 'Student', className: 'font-medium text-slate-900' },
            { key: 'class_name', header: 'Class' },
            { key: 'subject', header: 'Subject' },
            { key: 'assessment', header: 'Assessment' },
            { key: 'percentage', header: 'Score', align: 'right', render: (row) => formatPercent(row.percentage) },
            { key: 'peer_median', header: 'Peer median', align: 'right', render: (row) => formatPercent(row.peer_median) },
            { key: 'fences', header: 'IQR fences', align: 'right', render: (row) => `${row.lower_fence} – ${row.upper_fence}` },
            { key: 'z_score', header: 'z', align: 'right', render: (row) => row.z_score ?? 'n/a' },
            { key: 'direction', header: 'Direction', render: (row) => <Badge tone={row.direction === 'high' ? 'green' : 'amber'}>{row.direction === 'high' ? 'High (positive)' : 'Low'}</Badge> },
            { key: 'methods', header: 'Method', render: (row) => row.methods.join(' + ') },
        ],
    },
    {
        key: 'sudden_changes',
        title: 'Sudden changes between consecutive assessments',
        description: 'Improvements and declines larger than the configured threshold.',
        columns: [
            { key: 'student_name', header: 'Student', className: 'font-medium text-slate-900' },
            { key: 'subject', header: 'Subject' },
            { key: 'from_assessment', header: 'From' },
            { key: 'to_assessment', header: 'To' },
            { key: 'change', header: 'Change', align: 'right', render: (row) => <span className={row.change > 0 ? 'text-emerald-700' : 'text-rose-700'}>{formatSigned(row.change)}</span> },
            { key: 'direction', header: 'Type', render: (row) => <Badge tone={row.direction === 'improvement' ? 'green' : 'red'}>{row.direction === 'improvement' ? 'Improvement' : 'Decline'}</Badge> },
        ],
    },
    {
        key: 'low_performance',
        title: 'Low academic performance (benchmark-based, not statistical)',
        description: 'Subject averages in the High-severity band for an assessment.',
        columns: [
            { key: 'student_name', header: 'Student', className: 'font-medium text-slate-900' },
            { key: 'class_name', header: 'Class' },
            { key: 'subject', header: 'Subject' },
            { key: 'assessment', header: 'Assessment' },
            { key: 'percentage', header: 'Score', align: 'right', render: (row) => formatPercent(row.percentage) },
        ],
    },
    {
        key: 'data_quality',
        title: 'Data-quality anomalies',
        description: 'Inconsistent repeated metrics, missing metrics and incomplete coverage.',
        columns: [
            { key: 'student_name', header: 'Student', className: 'font-medium text-slate-900' },
            { key: 'label', header: 'Issue' },
            { key: 'message', header: 'Detail' },
        ],
    },
];

export function AnomaliesTab({ filters }) {
    const state = useAnalytics(analyticsService.anomalies, filters);

    return (
        <AsyncContent state={state} loadingLabel="Detecting anomalies…">
            {(data) => (
                <div className="flex flex-col gap-6">
                    <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                        {[
                            ['Statistical outliers', data.summary.statistical_outliers, `${data.summary.negative_outliers} low · ${data.summary.positive_outliers} high`],
                            ['Sudden changes', data.summary.sudden_improvements + data.summary.sudden_declines, `${data.summary.sudden_improvements} up · ${data.summary.sudden_declines} down`],
                            ['Low performance flags', data.summary.low_performance, `Below ${data.parameters.low_performance_below}%`],
                            ['Data-quality issues', data.summary.data_quality, `${data.summary.peer_groups_analysed} peer groups analysed`],
                        ].map(([label, value, hint]) => (
                            <div key={label} className="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200/80">
                                <p className="text-xs font-medium text-slate-500">{label}</p>
                                <p className="mt-1 text-2xl font-semibold text-slate-900">{value}</p>
                                <p className="text-xs text-slate-500">{hint}</p>
                            </div>
                        ))}
                    </div>
                    <InfoCallout tone="method" title="Method">
                        <ul className="list-disc pl-4">
                            {data.notes.map((note) => (
                                <li key={note}>{note}</li>
                            ))}
                            <li>
                                Parameters: IQR × {data.parameters.iqr_multiplier} (n ≥ {data.parameters.min_peer_sample}); |z| ≥ {data.parameters.zscore_threshold} (n ≥ {data.parameters.min_zscore_sample}); sudden change ≥ {data.parameters.change_threshold} pp.
                            </li>
                        </ul>
                    </InfoCallout>
                    {data.skipped_groups.length ? (
                        <InfoCallout tone="warning" title={`${data.skipped_groups.length} peer group(s) skipped: sample too small`}>
                            {data.skipped_groups.map((group) => `${group.subject} / ${group.assessment} (n = ${group.n})`).join('; ')}
                        </InfoCallout>
                    ) : null}
                    {ANOMALY_SECTIONS.map((section) => (
                        <Card key={section.key}>
                            <CardHeader title={`${section.title} (${data[section.key].length})`} description={section.description} />
                            <div className="max-h-[420px] overflow-auto">
                                <DataTable dense rows={data[section.key]} columns={section.columns} rowKey={(row, index) => index} empty="None detected in this scope." />
                            </div>
                        </Card>
                    ))}
                </div>
            )}
        </AsyncContent>
    );
}

export function CorrelationsTab({ filters }) {
    const state = useAnalytics(analyticsService.correlations, filters);

    return (
        <AsyncContent state={state} loadingLabel="Calculating correlations…">
            {(data) => (
                <div className="flex flex-col gap-6">
                    <InfoCallout tone="warning" title="Correlation is not causation">
                        {data.caveat}
                    </InfoCallout>
                    <div className="grid gap-6 xl:grid-cols-2">
                        <AttendanceScatterChart correlation={data.attendance} byRisk={false} xLabel="Attendance" title="Attendance vs. academic average" />
                        <AttendanceScatterChart correlation={data.assignment} byRisk={false} xLabel="Assignment completion" title="Assignment completion vs. academic average" />
                    </div>
                    <Card>
                        <CardHeader title="Pearson correlation results" description="One observation per student; requires at least the minimum sample and non-zero variance." />
                        <DataTable
                            rowKey="label"
                            rows={[data.attendance, data.assignment]}
                            columns={[
                                { key: 'label', header: 'Metric vs. academic average', className: 'font-medium text-slate-900' },
                                { key: 'n', header: 'n', align: 'right' },
                                { key: 'r', header: 'r', align: 'right', render: (row) => row.r ?? '—' },
                                { key: 'r_squared', header: 'r²', align: 'right', render: (row) => row.r_squared ?? '—' },
                                { key: 'strength', header: 'Strength', render: (row) => (row.strength ? `${row.strength} ${row.direction}` : 'Not calculated') },
                                { key: 'interpretation', header: 'Interpretation', className: 'min-w-[20rem]' },
                            ]}
                        />
                    </Card>
                </div>
            )}
        </AsyncContent>
    );
}

