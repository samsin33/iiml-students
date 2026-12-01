import { FileDown, Target } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { Bar, BarChart, CartesianGrid, Cell, ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { SeverityBadge } from '../components/common/Badges';
import { Button } from '../components/common/Button';
import { Card, CardHeader } from '../components/common/Card';
import { ChartCard } from '../components/common/ChartCard';
import { DataTable } from '../components/common/DataTable';
import { FilterBar } from '../components/common/FilterBar';
import { Select } from '../components/common/Fields';
import { InfoCallout } from '../components/common/InfoCallout';
import { KpiCard } from '../components/common/KpiCard';
import { PageHeader } from '../components/common/PageHeader';
import { Pagination } from '../components/common/Pagination';
import { AsyncContent } from '../components/common/States';
import { useToast } from '../components/common/Toast';
import { axisProps, benchmarkLineProps, gridProps } from '../components/charts/chartTheme';
import { ChartTooltip } from '../components/charts/ChartTooltip';
import { SubjectGapChart } from '../components/dashboard/SubjectGapChart';
import { NoDataState } from '../components/imports/NoDataState';
import { useApi } from '../hooks/useApi';
import { useLookups } from '../hooks/useLookups';
import { useUrlFilters } from '../hooks/useUrlFilters';
import { analyticsService } from '../services/analyticsService';
import { reportService } from '../services/reportService';
import { CHART, SERIES, SEVERITY_COLORS } from '../utils/colors';
import { FILTER_KEYS } from '../utils/constants';
import { formatNumber, formatPercent, formatSigned } from '../utils/format';

const KEYS = [...FILTER_KEYS, 'severity', 'page'];

function TopicGapChart({ topics, benchmark }) {
    const counts = topics.reduce((all, topic) => ({ ...all, [topic.topic]: (all[topic.topic] ?? 0) + 1 }), {});
    const data = topics.map((topic) => ({ ...topic, label: counts[topic.topic] > 1 ? `${topic.topic} · ${topic.subject}` : topic.topic }));

    return (
        <ChartCard
            title="Topic averages vs. benchmark"
            description="Weakest topics first; colour shows the gap severity band (blue: meets the benchmark). Hover for the subject."
            height={Math.max(240, data.length * 28 + 40)}
            legend={[
                { label: 'Meets benchmark', color: SERIES[0] },
                { label: 'Low gap', color: SEVERITY_COLORS.low },
                { label: 'Moderate gap', color: SEVERITY_COLORS.moderate },
                { label: 'High gap', color: SEVERITY_COLORS.high },
            ]}
            table={{
                columns: [
                    { key: 'subject', header: 'Subject' },
                    { key: 'topic', header: 'Topic' },
                    { key: 'average', header: 'Average', align: 'right', render: (row) => formatPercent(row.average) },
                    { key: 'gap', header: 'Gap (pp)', align: 'right', render: (row) => formatNumber(row.gap) },
                    { key: 'severity', header: 'Severity', render: (row) => <SeverityBadge severity={row.severity} /> },
                    { key: 'percent_below_benchmark', header: '% students below', align: 'right', render: (row) => formatPercent(row.percent_below_benchmark) },
                ],
                rows: data,
            }}
        >
            <ResponsiveContainer width="100%" height="100%">
                <BarChart data={data} layout="vertical" margin={{ top: 0, right: 24, bottom: 0, left: 8 }}>
                    <CartesianGrid {...gridProps} horizontal={false} />
                    <XAxis type="number" domain={[0, 100]} {...axisProps} tickFormatter={(value) => `${value}%`} />
                    <YAxis type="category" dataKey="label" {...axisProps} width={170} tick={{ ...axisProps.tick, fontSize: 11 }} interval={0} />
                    <Tooltip cursor={{ fill: 'rgba(42,120,214,0.06)' }} content={<ChartTooltip labelFormatter={(label, payload) => `${payload[0]?.payload?.topic} (${payload[0]?.payload?.subject})`} footer={(payload) => `${formatPercent(payload[0]?.payload?.percent_below_benchmark)} of students below the benchmark`} />} />
                    <ReferenceLine x={benchmark} {...benchmarkLineProps} label={{ value: `${benchmark}%`, position: 'top', fill: CHART.secondary, fontSize: 11 }} />
                    <Bar isAnimationActive={false} dataKey="average" name="Topic average" radius={[0, 4, 4, 0]} maxBarSize={16}>
                        {data.map((row) => (
                            <Cell key={row.id} fill={row.severity ? SEVERITY_COLORS[row.severity] : SERIES[0]} />
                        ))}
                    </Bar>
                </BarChart>
            </ResponsiveContainer>
        </ChartCard>
    );
}

function SideList({ title, description, rows, columns }) {
    return (
        <Card>
            <CardHeader title={title} description={description} />
            <div className="max-h-[360px] overflow-auto">
                <DataTable dense rows={rows} columns={columns} rowKey={(row, index) => index} empty="None in this scope." />
            </div>
        </Card>
    );
}

export default function LearningGapsPage() {
    const toast = useToast();
    const { lookups } = useLookups();
    const { filters, setFilters, resetFilters, activeCount } = useUrlFilters(KEYS);
    const state = useApi((signal) => analyticsService.learningGaps({ ...filters, per_page: 20 }, signal), [JSON.stringify(filters)]);
    const [downloading, setDownloading] = useState(null);
    const { severity, page, ...reportFilters } = filters;

    const download = async (format) => {
        setDownloading(format);

        try {
            await reportService.download('/reports/learning-gaps', reportFilters, format);
            toast.success(`Learning gap report (${format.toUpperCase()}) downloaded.`);
        } catch (error) {
            toast.error(error.message);
        } finally {
            setDownloading(null);
        }
    };

    const studentLink = (row) => (
        <Link to={`/students/${row.student_id}`} className="font-medium whitespace-nowrap text-slate-900 hover:text-indigo-600">
            {row.student_name}
        </Link>
    );

    return (
        <div className="flex flex-col gap-6">
            <PageHeader
                title="Learning gaps"
                description="Where performance falls below the configured benchmark: by topic, by subject and for each student, with severity and evidence."
                actions={
                    <>
                        <Button variant="secondary" icon={FileDown} onClick={() => download('pdf')} loading={downloading === 'pdf'} disabled={downloading !== null || lookups?.has_data === false}>
                            PDF report
                        </Button>
                        <Button variant="secondary" icon={FileDown} onClick={() => download('csv')} loading={downloading === 'csv'} disabled={downloading !== null || lookups?.has_data === false}>
                            CSV
                        </Button>
                    </>
                }
            />
            {lookups && !lookups.has_data ? (
                <NoDataState />
            ) : (
                <>
                    <FilterBar filters={filters} setFilters={setFilters} resetFilters={resetFilters} activeCount={activeCount} />
                    <AsyncContent state={state} loadingLabel="Identifying learning gaps…">
                        {(data) => (
                            <div className="flex flex-col gap-6">
                                <InfoCallout tone="info" title={`Benchmark ${data.benchmark}% · severity bands: ${data.bands.map((band) => `${band.label} ${band.from}–${band.to}%`).join(', ')}`}>
                                    {data.caveat}
                                </InfoCallout>
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                                    <KpiCard label="Student–topic gaps" value={data.summary.total_gaps} icon={Target} hint={`${data.summary.students_with_gaps} of ${data.summary.students_assessed} students affected`} />
                                    <KpiCard label="High severity" value={data.summary.by_severity.high} tone="critical" hint={`Below ${data.bands[2].to}%`} />
                                    <KpiCard label="Moderate severity" value={data.summary.by_severity.moderate} tone="warning" hint={`${data.bands[1].from}–${data.bands[1].to}%`} />
                                    <KpiCard label="Topics below benchmark" value={`${data.summary.topics_below_benchmark} / ${data.summary.topics_assessed}`} tone="neutral" hint="Cohort topic averages" />
                                </div>
                                <div className="grid gap-6 xl:grid-cols-2">
                                    <TopicGapChart topics={data.topic_gaps} benchmark={data.benchmark} />
                                    <div className="flex flex-col gap-6">
                                        <SubjectGapChart gaps={data.subject_severity} bands={data.bands} />
                                        <Card>
                                            <CardHeader title="Subject-level gaps" description="Cohort subject averages against the benchmark." />
                                            <DataTable
                                                dense
                                                rowKey="id"
                                                rows={data.subject_gaps}
                                                columns={[
                                                    { key: 'subject', header: 'Subject', className: 'font-medium text-slate-900' },
                                                    { key: 'average', header: 'Average', align: 'right', render: (row) => formatPercent(row.average) },
                                                    { key: 'gap', header: 'Gap', align: 'right', className: 'whitespace-nowrap', render: (row) => (row.gap > 0 ? `${formatNumber(row.gap)} pp` : '—') },
                                                    { key: 'severity', header: 'Severity', render: (row) => <SeverityBadge severity={row.severity} /> },
                                                    { key: 'below', header: 'Students below', align: 'right', render: (row) => `${row.students_below_benchmark} / ${row.students_assessed}` },
                                                ]}
                                            />
                                        </Card>
                                    </div>
                                </div>
                                <Card>
                                    <CardHeader
                                        title={`Student learning gaps (${data.student_gaps.meta.total})`}
                                        description="Most severe first. Gap = benchmark − topic average (percentage points)."
                                        actions={
                                            <Select
                                                label="Severity"
                                                hideLabel
                                                value={filters.severity}
                                                onChange={(value) => setFilters({ severity: value })}
                                                options={[
                                                    { value: 'high', label: 'High severity' },
                                                    { value: 'moderate', label: 'Moderate severity' },
                                                    { value: 'low', label: 'Low severity' },
                                                ]}
                                                placeholder="All severities"
                                            />
                                        }
                                    />
                                    <DataTable
                                        rowKey={(row) => `${row.student_id}-${row.topic_id}`}
                                        rows={data.student_gaps.data}
                                        empty="No learning gaps match these filters."
                                        columns={[
                                            { key: 'student', header: 'Student', render: studentLink },
                                            { key: 'class_name', header: 'Class', className: 'whitespace-nowrap' },
                                            { key: 'subject', header: 'Subject' },
                                            { key: 'topic', header: 'Topic' },
                                            { key: 'score_percentage', header: 'Score', align: 'right', render: (row) => formatPercent(row.score_percentage) },
                                            { key: 'class_average', header: 'Class avg.', align: 'right', render: (row) => formatPercent(row.class_average) },
                                            { key: 'gap', header: 'Gap', align: 'right', className: 'whitespace-nowrap', render: (row) => `${formatNumber(row.gap)} pp` },
                                            { key: 'severity', header: 'Severity', render: (row) => <SeverityBadge severity={row.severity} /> },
                                            { key: 'evidence', header: 'Evidence', className: 'min-w-[22rem] text-xs text-slate-500' },
                                        ]}
                                    />
                                    <Pagination meta={data.student_gaps.meta} onPageChange={(next) => setFilters({ page: next, severity: filters.severity })} label="gaps" />
                                </Card>
                                <div className="grid gap-6 xl:grid-cols-3">
                                    <SideList
                                        title="Improvement opportunities"
                                        description="Low-severity gaps closest to the benchmark."
                                        rows={data.improvement_opportunities}
                                        columns={[
                                            { key: 'student', header: 'Student', render: studentLink },
                                            { key: 'topic', header: 'Topic' },
                                            { key: 'gap', header: 'Gap', align: 'right', render: (row) => `${formatNumber(row.gap)} pp` },
                                        ]}
                                    />
                                    <SideList
                                        title="Below class average"
                                        description="Subject averages at least 10 pp below the class."
                                        rows={data.below_class_average}
                                        columns={[
                                            { key: 'student', header: 'Student', render: studentLink },
                                            { key: 'subject', header: 'Subject' },
                                            { key: 'difference', header: 'vs. class', align: 'right', render: (row) => formatSigned(row.difference) },
                                        ]}
                                    />
                                    <SideList
                                        title="Performance declines"
                                        description="Latest vs. first assessment, at least 10 pp lower."
                                        rows={data.declines}
                                        columns={[
                                            { key: 'student', header: 'Student', render: studentLink },
                                            { key: 'subject', header: 'Subject' },
                                            { key: 'change', header: 'Change', align: 'right', render: (row) => formatSigned(row.change) },
                                        ]}
                                    />
                                </div>
                            </div>
                        )}
                    </AsyncContent>
                </>
            )}
        </div>
    );
}
