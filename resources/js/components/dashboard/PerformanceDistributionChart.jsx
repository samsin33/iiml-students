import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { SERIES } from '../../utils/colors';
import { ChartCard } from '../common/ChartCard';
import { axisProps, gridProps } from '../charts/chartTheme';
import { ChartTooltip } from '../charts/ChartTooltip';

export function PerformanceDistributionChart({ bins }) {
    const total = bins.reduce((sum, bin) => sum + bin.count, 0);

    return (
        <ChartCard
            title="Performance distribution"
            description="Number of students in each band of overall average (%)."
            empty={total === 0}
            table={{
                columns: [
                    { key: 'label', header: 'Average band (%)' },
                    { key: 'count', header: 'Students', align: 'right' },
                ],
                rows: bins,
            }}
        >
            <ResponsiveContainer width="100%" height="100%">
                <BarChart data={bins} margin={{ top: 8, right: 8, bottom: 0, left: -16 }} barCategoryGap={2}>
                    <CartesianGrid {...gridProps} vertical={false} />
                    <XAxis dataKey="label" {...axisProps} interval={0} tick={{ ...axisProps.tick, fontSize: 11 }} />
                    <YAxis {...axisProps} allowDecimals={false} />
                    <Tooltip cursor={{ fill: 'rgba(42,120,214,0.06)' }} content={<ChartTooltip valueFormatter={(value) => `${value} student${value === 1 ? '' : 's'}`} labelFormatter={(label) => `Average ${label}%`} />} />
                    <Bar isAnimationActive={false} dataKey="count" name="Students" fill={SERIES[0]} radius={[4, 4, 0, 0]} maxBarSize={24} />
                </BarChart>
            </ResponsiveContainer>
        </ChartCard>
    );
}
