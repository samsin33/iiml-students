import { CartesianGrid, ReferenceLine, ResponsiveContainer, Scatter, ScatterChart, Tooltip, XAxis, YAxis, ZAxis } from 'recharts';
import { CHART, RISK_COLORS, SERIES } from '../../utils/colors';
import { formatPercent } from '../../utils/format';
import { ChartCard } from '../common/ChartCard';
import { axisProps, benchmarkLineProps, gridProps, percentDomain, percentTicks } from '../charts/chartTheme';

const GROUPS = [
    ['low', 'Low risk'],
    ['moderate', 'Moderate risk'],
    ['high', 'High risk'],
];

function ScatterTooltip({ active, payload, xLabel }) {
    if (!active || !payload?.length) {
        return null;
    }

    const point = payload[0].payload;

    return (
        <div className="rounded-lg bg-white px-3 py-2 text-xs shadow-lg ring-1 ring-slate-200">
            <p className="font-semibold text-slate-900">{point.name}</p>
            <p className="text-slate-500">
                {point.student_code} · {point.class_name}
            </p>
            <p className="mt-1 text-slate-600">
                {xLabel}: <span className="font-medium text-slate-900">{formatPercent(point.x)}</span>
            </p>
            <p className="text-slate-600">
                Academic average: <span className="font-medium text-slate-900">{formatPercent(point.y)}</span>
            </p>
        </div>
    );
}

/**
 * Engagement metric (x) vs. academic average (y), one dot per student, with Pearson's r.
 */
export function AttendanceScatterChart({ correlation, benchmark, threshold, xLabel = 'Attendance', title = 'Attendance vs. academic performance', byRisk = true }) {
    const points = correlation?.points ?? [];
    const groups = byRisk
        ? GROUPS.map(([key, label]) => ({ key, label, color: RISK_COLORS[key], data: points.filter((point) => (point.risk_category ?? 'low') === key) })).filter((group) => group.data.length > 0)
        : [{ key: 'all', label: 'Students', color: SERIES[0], data: points }];

    return (
        <ChartCard
            title={title}
            description={correlation?.sufficient ? `Pearson r = ${correlation.r} (r² = ${correlation.r_squared}, n = ${correlation.n}).` : 'One dot per student.'}
            empty={points.length === 0}
            emptyMessage={correlation?.interpretation ?? 'No metric data in scope.'}
            legend={byRisk && groups.length > 1 ? groups.map((group) => ({ label: group.label, color: group.color })) : undefined}
            table={{
                columns: [
                    { key: 'name', header: 'Student' },
                    { key: 'class_name', header: 'Class' },
                    { key: 'x', header: xLabel, align: 'right', render: (row) => formatPercent(row.x) },
                    { key: 'y', header: 'Academic average', align: 'right', render: (row) => formatPercent(row.y) },
                ],
                rows: points,
            }}
            footer={
                <>
                    <span className="font-medium text-slate-700">{correlation?.interpretation}</span> Correlation does not establish causation.
                </>
            }
        >
            <ResponsiveContainer width="100%" height="100%">
                <ScatterChart margin={{ top: 8, right: 16, bottom: 8, left: -8 }}>
                    <CartesianGrid {...gridProps} />
                    <XAxis type="number" dataKey="x" name={xLabel} domain={percentDomain(points.map((point) => point.x), threshold ? [threshold] : [])} ticks={percentTicks(percentDomain(points.map((point) => point.x), threshold ? [threshold] : []))} {...axisProps} tickFormatter={(value) => `${value}%`} />
                    <YAxis type="number" dataKey="y" name="Average" domain={percentDomain(points.map((point) => point.y), [benchmark])} ticks={percentTicks(percentDomain(points.map((point) => point.y), [benchmark]))} {...axisProps} tickFormatter={(value) => `${value}%`} />
                    <ZAxis range={[64, 64]} />
                    <Tooltip cursor={{ strokeDasharray: '3 3', stroke: CHART.axis }} content={<ScatterTooltip xLabel={xLabel} />} />
                    {benchmark ? <ReferenceLine y={benchmark} {...benchmarkLineProps} /> : null}
                    {threshold ? <ReferenceLine x={threshold} {...benchmarkLineProps} /> : null}
                    {groups.map((group) => (
                        <Scatter isAnimationActive={false} key={group.key} name={group.label} data={group.data} fill={group.color} stroke={CHART.surface} strokeWidth={2} />
                    ))}
                </ScatterChart>
            </ResponsiveContainer>
        </ChartCard>
    );
}
