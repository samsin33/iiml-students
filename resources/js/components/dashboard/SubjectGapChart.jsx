import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { CHART, SEVERITY_COLORS } from '../../utils/colors';
import { ChartCard } from '../common/ChartCard';
import { axisProps, gridProps } from '../charts/chartTheme';
import { ChartTooltip } from '../charts/ChartTooltip';

/**
 * Student–topic learning gaps per subject, stacked by severity (2px surface gap between segments).
 */
export function SubjectGapChart({ gaps, bands = [] }) {
    const total = gaps.reduce((sum, row) => sum + row.low + row.moderate + row.high, 0);
    const bandLabel = (severity, fallback) => {
        const band = bands.find((item) => item.severity === severity);

        return band ? `${band.label} (${band.from}–${band.to}%)` : fallback;
    };
    const series = [
        ['high', bandLabel('high', 'High')],
        ['moderate', bandLabel('moderate', 'Moderate')],
        ['low', bandLabel('low', 'Low')],
    ];

    return (
        <ChartCard
            title="Subject-wise learning gaps"
            description="Count of student–topic averages below the benchmark, by severity."
            empty={total === 0}
            emptyMessage="No learning gaps below the benchmark in this scope."
            height={Math.max(200, gaps.length * 40 + 40)}
            legend={series.map(([key, label]) => ({ label, color: SEVERITY_COLORS[key] }))}
            table={{
                columns: [
                    { key: 'subject', header: 'Subject' },
                    { key: 'high', header: 'High', align: 'right' },
                    { key: 'moderate', header: 'Moderate', align: 'right' },
                    { key: 'low', header: 'Low', align: 'right' },
                ],
                rows: gaps,
            }}
        >
            <ResponsiveContainer width="100%" height="100%">
                <BarChart data={gaps} layout="vertical" margin={{ top: 0, right: 16, bottom: 0, left: 8 }}>
                    <CartesianGrid {...gridProps} horizontal={false} />
                    <XAxis type="number" allowDecimals={false} {...axisProps} />
                    <YAxis type="category" dataKey="subject" {...axisProps} width={120} />
                    <Tooltip cursor={{ fill: 'rgba(42,120,214,0.06)' }} content={<ChartTooltip valueFormatter={(value) => `${value} gap${value === 1 ? '' : 's'}`} />} />
                    {series.map(([key, label]) => (
                        <Bar isAnimationActive={false} key={key} dataKey={key} name={label} stackId="gaps" fill={SEVERITY_COLORS[key]} stroke={CHART.surface} strokeWidth={2} maxBarSize={22} />
                    ))}
                </BarChart>
            </ResponsiveContainer>
        </ChartCard>
    );
}
