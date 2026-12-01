import { ChevronDown, ChevronRight, FileDown, Settings } from 'lucide-react';
import { Fragment, useState } from 'react';
import { Link } from 'react-router';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { RiskBadge, TrendBadge } from '../components/common/Badges';
import { Button, ButtonLink } from '../components/common/Button';
import { Card, CardHeader } from '../components/common/Card';
import { ChartCard } from '../components/common/ChartCard';
import { DataTable } from '../components/common/DataTable';
import { FilterBar } from '../components/common/FilterBar';
import { InfoCallout } from '../components/common/InfoCallout';
import { PageHeader } from '../components/common/PageHeader';
import { AsyncContent } from '../components/common/States';
import { useToast } from '../components/common/Toast';
import { axisProps, gridProps } from '../components/charts/chartTheme';
import { ChartTooltip } from '../components/charts/ChartTooltip';
import { RiskDistribution } from '../components/dashboard/RiskDistribution';
import { NoDataState } from '../components/imports/NoDataState';
import { useApi } from '../hooks/useApi';
import { useLookups } from '../hooks/useLookups';
import { useUrlFilters } from '../hooks/useUrlFilters';
import { analyticsService } from '../services/analyticsService';
import { reportService } from '../services/reportService';
import { CHART, SERIES } from '../utils/colors';
import { FILTER_KEYS } from '../utils/constants';
import { formatNumber, formatPercent } from '../utils/format';

const COMPONENTS = [
    ['academic', 'Academic', SERIES[0]],
    ['attendance', 'Attendance', SERIES[1]],
    ['assignment', 'Assignment', SERIES[2]],
];

function StudentRiskTable({ students }) {
    const [expanded, setExpanded] = useState(null);

    return (
        <div className="overflow-x-auto">
            <table className="min-w-full divide-y divide-slate-100 text-sm">
                <thead className="bg-slate-50/80 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                    <tr>
                        <th className="px-4 py-2 text-left">Student</th>
                        <th className="px-4 py-2 text-left">Class</th>
                        <th className="px-4 py-2 text-right">Overall</th>
                        <th className="px-4 py-2 text-right">Attendance</th>
                        <th className="px-4 py-2 text-right">Assignments</th>
                        <th className="px-4 py-2 text-right">Score</th>
                        <th className="px-4 py-2 text-left">Category</th>
                        <th className="px-4 py-2 text-left">Trend</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 bg-white">
                    {students.map((student) => (
                        <Fragment key={student.student_id}>
                            <tr className="hover:bg-slate-50/60">
                                <td className="px-4 py-2.5">
                                    <button
                                        type="button"
                                        className="inline-flex items-center gap-1 text-left font-medium text-slate-900"
                                        aria-expanded={expanded === student.student_id}
                                        onClick={() => setExpanded(expanded === student.student_id ? null : student.student_id)}
                                    >
                                        {expanded === student.student_id ? <ChevronDown className="size-4 text-slate-400" aria-hidden="true" /> : <ChevronRight className="size-4 text-slate-400" aria-hidden="true" />}
                                        {student.student_name}
                                    </button>
                                    <p className="pl-5 text-xs text-slate-500">{student.student_code}</p>
                                </td>
                                <td className="px-4 py-2.5 text-slate-600">{student.class_name}</td>
                                <td className="px-4 py-2.5 text-right tabular-nums">{formatPercent(student.overall_average)}</td>
                                <td className="px-4 py-2.5 text-right tabular-nums">{formatPercent(student.attendance_percentage)}</td>
                                <td className="px-4 py-2.5 text-right tabular-nums">{formatPercent(student.assignment_completion_percentage)}</td>
                                <td className="px-4 py-2.5 text-right font-semibold tabular-nums">{formatNumber(student.risk_score)}</td>
                                <td className="px-4 py-2.5">
                                    <RiskBadge category={student.risk_category} incomplete={student.is_incomplete} />
                                </td>
                                <td className="px-4 py-2.5">
                                    <TrendBadge trend={student.trend} />
                                </td>
                            </tr>
                            {expanded === student.student_id ? (
                                <tr className="bg-slate-50/60">
                                    <td colSpan={8} className="px-6 py-3">
                                        <ul className="flex flex-col gap-1.5 text-xs leading-5 text-slate-600">
                                            {student.factors.map((factor) => (
                                                <li key={factor.key}>
                                                    <span className="font-semibold text-slate-800">{factor.label}: </span>
                                                    {factor.explanation}
                                                </li>
                                            ))}
                                        </ul>
                                        <Link to={`/students/${student.student_id}?tab=risk`} className="mt-2 inline-block text-xs font-medium text-indigo-600 hover:text-indigo-500">
                                            Open full risk breakdown →
                                        </Link>
                                    </td>
                                </tr>
                            ) : null}
                        </Fragment>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export default function RiskAnalysisPage() {
    const toast = useToast();
    const { lookups } = useLookups();
    const { filters, setFilters, resetFilters, activeCount } = useUrlFilters(FILTER_KEYS);
    const state = useApi((signal) => analyticsService.riskDistribution(filters, signal), [JSON.stringify(filters)]);
    const [downloading, setDownloading] = useState(null);

    const download = async (format) => {
        setDownloading(format);

        try {
            await reportService.download('/reports/risk-analysis', filters, format);
            toast.success(`Academic risk report (${format.toUpperCase()}) downloaded.`);
        } catch (error) {
            toast.error(error.message);
        } finally {
            setDownloading(null);
        }
    };

    return (
        <div className="flex flex-col gap-6">
            <PageHeader
                title="Risk analysis"
                description="Explainable, rule-based academic risk scores (0–100) built from academic, attendance and assignment shortfalls."
                actions={
                    <>
                        <ButtonLink to="/settings" variant="ghost" icon={Settings}>
                            Weights &amp; thresholds
                        </ButtonLink>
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
                    <AsyncContent state={state} loadingLabel="Loading risk scores…">
                        {(data) => (
                            <div className="flex flex-col gap-6">
                                <InfoCallout tone="method" title={data.label}>
                                    {data.methodology.overall} {data.incomplete_count > 0 ? `${data.incomplete_count} score(s) in scope are marked incomplete (*).` : ''}
                                </InfoCallout>
                                <div className="grid gap-6 xl:grid-cols-2">
                                    <RiskDistribution
                                        categories={data.categories}
                                        title="Risk categories"
                                        footer={
                                            <ul className="flex flex-col gap-1">
                                                {data.methodology.categories.map((category) => (
                                                    <li key={category.category}>
                                                        <span className="font-medium text-slate-700">{category.label}:</span> score {category.from} to {category.category === 'high' ? '100' : `below ${category.to}`}
                                                    </li>
                                                ))}
                                                <li>Weights: {data.methodology.components.filter((item) => item.enabled).map((item) => `${item.label.toLowerCase()} ${item.weight}%`).join(', ')}.</li>
                                            </ul>
                                        }
                                    />
                                    <ChartCard
                                        title="Risk score distribution"
                                        description="Number of students per 10-point band of risk score."
                                        empty={data.total_students === 0}
                                        table={{ columns: [{ key: 'label', header: 'Score band' }, { key: 'count', header: 'Students', align: 'right' }], rows: data.score_histogram }}
                                    >
                                        <ResponsiveContainer width="100%" height="100%">
                                            <BarChart data={data.score_histogram} margin={{ top: 8, right: 8, bottom: 0, left: -16 }}>
                                                <CartesianGrid {...gridProps} vertical={false} />
                                                <XAxis dataKey="label" {...axisProps} interval={0} tick={{ ...axisProps.tick, fontSize: 11 }} />
                                                <YAxis {...axisProps} allowDecimals={false} />
                                                <Tooltip cursor={{ fill: 'rgba(42,120,214,0.06)' }} content={<ChartTooltip valueFormatter={(value) => `${value} student(s)`} labelFormatter={(label) => `Risk score ${label}`} />} />
                                                <Bar isAnimationActive={false} dataKey="count" name="Students" fill={SERIES[0]} radius={[4, 4, 0, 0]} maxBarSize={24} />
                                            </BarChart>
                                        </ResponsiveContainer>
                                    </ChartCard>
                                </div>
                                <div className="grid gap-6 xl:grid-cols-2">
                                    <ChartCard
                                        title="Average contribution by category"
                                        description="Mean points contributed by each factor (stacked)."
                                        legend={COMPONENTS.map(([, label, color]) => ({ label, color }))}
                                        table={{
                                            columns: [
                                                { key: 'label', header: 'Category' },
                                                { key: 'students', header: 'Students', align: 'right' },
                                                ...COMPONENTS.map(([key, label]) => ({ key, header: label, align: 'right', render: (row) => formatNumber(row[key], 2) })),
                                            ],
                                            rows: data.contributions_by_category,
                                        }}
                                    >
                                        <ResponsiveContainer width="100%" height="100%">
                                            <BarChart data={data.contributions_by_category} margin={{ top: 8, right: 8, bottom: 0, left: -16 }}>
                                                <CartesianGrid {...gridProps} vertical={false} />
                                                <XAxis dataKey="label" {...axisProps} />
                                                <YAxis {...axisProps} />
                                                <Tooltip cursor={{ fill: 'rgba(42,120,214,0.06)' }} content={<ChartTooltip valueFormatter={(value) => `${formatNumber(value, 2)} pts`} />} />
                                                {COMPONENTS.map(([key, label, color]) => (
                                                    <Bar isAnimationActive={false} key={key} dataKey={key} name={label} stackId="risk" fill={color} stroke={CHART.surface} strokeWidth={2} maxBarSize={36} />
                                                ))}
                                            </BarChart>
                                        </ResponsiveContainer>
                                    </ChartCard>
                                    <Card>
                                        <CardHeader title="Formulas, weights and categories" />
                                        <DataTable
                                            dense
                                            rowKey="key"
                                            rows={data.methodology.components}
                                            columns={[
                                                { key: 'label', header: 'Component', className: 'font-medium text-slate-900' },
                                                { key: 'weight', header: 'Weight', align: 'right', render: (row) => (row.enabled ? formatPercent(row.weight, 0) : 'Disabled') },
                                                { key: 'formula', header: 'Formula', render: (row) => <code className="text-xs">{row.formula}</code> },
                                            ]}
                                        />
                                        <ul className="flex flex-wrap gap-2 border-t border-slate-100 px-5 py-3 text-xs text-slate-600">
                                            {data.methodology.categories.map((category) => (
                                                <li key={category.category} className="rounded-full bg-slate-100 px-2.5 py-1">
                                                    {category.label}: {category.from}–{category.to}
                                                </li>
                                            ))}
                                        </ul>
                                    </Card>
                                </div>
                                <Card>
                                    <CardHeader title={`Students by risk score (${data.total_students})`} description="Expand a row to see exactly how the score was calculated." />
                                    <StudentRiskTable students={data.students} />
                                </Card>
                            </div>
                        )}
                    </AsyncContent>
                </>
            )}
        </div>
    );
}
