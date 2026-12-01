import { Bar, BarChart, CartesianGrid, Line, LineChart, ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { useLookups } from '../../hooks/useLookups';
import { CHART, colorForEntity, SERIES } from '../../utils/colors';
import { formatDate, formatPercent } from '../../utils/format';
import { ChartCard } from '../common/ChartCard';
import { axisProps, benchmarkLineProps, gridProps, percentDomain, percentTicks } from '../charts/chartTheme';
import { ChartTooltip } from '../charts/ChartTooltip';

const STUDENT = SERIES[0];
const CLASS = SERIES[1];

export function SubjectComparisonChart({ subjects, benchmark }) {
    return (
        <ChartCard
            title="Subject performance vs. class average"
            description="Student average and class average per subject."
            empty={subjects.length === 0}
            legend={[
                { label: 'Student', color: STUDENT },
                { label: 'Class average', color: CLASS },
                { label: `Benchmark (${benchmark}%)`, color: CHART.benchmark, type: 'dashed' },
            ]}
            table={{
                columns: [
                    { key: 'subject', header: 'Subject' },
                    { key: 'average', header: 'Student', align: 'right', render: (row) => formatPercent(row.average) },
                    { key: 'class_average', header: 'Class', align: 'right', render: (row) => formatPercent(row.class_average) },
                ],
                rows: subjects,
            }}
        >
            <ResponsiveContainer width="100%" height="100%">
                <BarChart data={subjects} margin={{ top: 8, right: 8, bottom: 0, left: -16 }} barGap={2}>
                    <CartesianGrid {...gridProps} vertical={false} />
                    <XAxis dataKey="subject" {...axisProps} interval={0} tick={{ ...axisProps.tick, fontSize: 11 }} />
                    <YAxis domain={[0, 100]} {...axisProps} tickFormatter={(value) => `${value}%`} />
                    <Tooltip cursor={{ fill: 'rgba(42,120,214,0.06)' }} content={<ChartTooltip />} />
                    <ReferenceLine y={benchmark} {...benchmarkLineProps} />
                    <Bar isAnimationActive={false} dataKey="average" name="Student" fill={STUDENT} radius={[4, 4, 0, 0]} maxBarSize={20} />
                    <Bar isAnimationActive={false} dataKey="class_average" name="Class average" fill={CLASS} radius={[4, 4, 0, 0]} maxBarSize={20} />
                </BarChart>
            </ResponsiveContainer>
        </ChartCard>
    );
}

export function StudentTrendChart({ series, benchmark }) {
    const values = series.flatMap((point) => [point.average, point.class_average]);

    return (
        <ChartCard
            title="Performance trend across assessments"
            description="Chronological assessment averages. Describes past results only."
            empty={series.length === 0}
            legend={[
                { label: 'Student', color: STUDENT, type: 'line' },
                { label: 'Class average', color: CLASS, type: 'line' },
                { label: `Benchmark (${benchmark}%)`, color: CHART.benchmark, type: 'dashed' },
            ]}
            table={{
                columns: [
                    { key: 'label', header: 'Assessment' },
                    { key: 'date', header: 'Date', render: (row) => formatDate(row.date) },
                    { key: 'average', header: 'Student', align: 'right', render: (row) => formatPercent(row.average) },
                    { key: 'class_average', header: 'Class', align: 'right', render: (row) => formatPercent(row.class_average) },
                ],
                rows: series,
            }}
        >
            <ResponsiveContainer width="100%" height="100%">
                <LineChart data={series} margin={{ top: 8, right: 16, bottom: 0, left: -16 }}>
                    <CartesianGrid {...gridProps} vertical={false} />
                    <XAxis dataKey="label" {...axisProps} interval={0} padding={{ left: 24, right: 24 }} tick={{ ...axisProps.tick, fontSize: 11 }} />
                    <YAxis domain={percentDomain(values, [benchmark])} ticks={percentTicks(percentDomain(values, [benchmark]))} {...axisProps} tickFormatter={(value) => `${value}%`} />
                    <Tooltip content={<ChartTooltip labelFormatter={(label, payload) => `${label} · ${formatDate(payload[0]?.payload?.date)}`} />} />
                    <ReferenceLine y={benchmark} {...benchmarkLineProps} />
                    <Line isAnimationActive={false} type="monotone" dataKey="class_average" name="Class average" stroke={CLASS} strokeWidth={2} dot={{ r: 4, strokeWidth: 2, stroke: CHART.surface, fill: CLASS }} />
                    <Line isAnimationActive={false} type="monotone" dataKey="average" name="Student" stroke={STUDENT} strokeWidth={2} dot={{ r: 4, strokeWidth: 2, stroke: CHART.surface, fill: STUDENT }} activeDot={{ r: 5 }} />
                </LineChart>
            </ResponsiveContainer>
        </ChartCard>
    );
}

export function SubjectTrendChart({ series, subjectNames: names, benchmark }) {
    const { subjectNames } = useLookups();
    const ordered = [...names].sort((a, b) => subjectNames.indexOf(a) - subjectNames.indexOf(b));
    const values = series.flatMap((point) => ordered.map((name) => point[name]));

    return (
        <ChartCard
            title="Subject trends"
            description="Each subject’s average per assessment."
            empty={series.length === 0}
            legend={ordered.map((name) => ({ label: name, color: colorForEntity(name, subjectNames), type: 'line' }))}
            table={{
                columns: [{ key: 'label', header: 'Assessment' }, ...ordered.map((name) => ({ key: name, header: name, align: 'right', render: (row) => formatPercent(row[name]) }))],
                rows: series,
            }}
        >
            <ResponsiveContainer width="100%" height="100%">
                <LineChart data={series} margin={{ top: 8, right: 16, bottom: 0, left: -16 }}>
                    <CartesianGrid {...gridProps} vertical={false} />
                    <XAxis dataKey="label" {...axisProps} interval={0} padding={{ left: 24, right: 24 }} tick={{ ...axisProps.tick, fontSize: 11 }} />
                    <YAxis domain={percentDomain(values, [benchmark])} ticks={percentTicks(percentDomain(values, [benchmark]))} {...axisProps} tickFormatter={(value) => `${value}%`} />
                    <Tooltip content={<ChartTooltip />} />
                    <ReferenceLine y={benchmark} {...benchmarkLineProps} />
                    {ordered.map((name) => (
                        <Line isAnimationActive={false} key={name} type="monotone" dataKey={name} name={name} stroke={colorForEntity(name, subjectNames)} strokeWidth={2} dot={{ r: 4, strokeWidth: 2, stroke: CHART.surface, fill: colorForEntity(name, subjectNames) }} connectNulls />
                    ))}
                </LineChart>
            </ResponsiveContainer>
        </ChartCard>
    );
}
