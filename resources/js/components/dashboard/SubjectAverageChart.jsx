import { Bar, BarChart, CartesianGrid, LabelList, ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { CHART, SERIES } from '../../utils/colors';
import { formatPercent } from '../../utils/format';
import { ChartCard } from '../common/ChartCard';
import { axisProps, benchmarkLineProps, gridProps } from '../charts/chartTheme';
import { BarValueLabel } from '../charts/BarValueLabel';
import { ChartTooltip } from '../charts/ChartTooltip';

export function SubjectAverageChart({ subjects, benchmark, title = 'Subject-wise average performance', description = 'Mean score percentage per subject; dashed line marks the benchmark.' }) {
    const height = Math.max(200, subjects.length * 40 + 40);

    return (
        <ChartCard
            title={title}
            description={description}
            empty={subjects.length === 0}
            height={height}
            legend={[{ label: `Benchmark (${benchmark}%)`, color: CHART.benchmark, type: 'dashed' }]}
            table={{
                columns: [
                    { key: 'subject', header: 'Subject' },
                    { key: 'average', header: 'Average', align: 'right', render: (row) => formatPercent(row.average) },
                    { key: 'students', header: 'Students', align: 'right' },
                ],
                rows: subjects,
            }}
        >
            <ResponsiveContainer width="100%" height="100%">
                <BarChart data={subjects} layout="vertical" margin={{ top: 4, right: 40, bottom: 0, left: 8 }}>
                    <CartesianGrid {...gridProps} horizontal={false} />
                    <XAxis type="number" domain={[0, 100]} {...axisProps} tickFormatter={(value) => `${value}%`} />
                    <YAxis type="category" dataKey="subject" {...axisProps} width={120} />
                    <Tooltip cursor={{ fill: 'rgba(42,120,214,0.06)' }} content={<ChartTooltip />} />
                    <ReferenceLine x={benchmark} {...benchmarkLineProps} />
                    <Bar isAnimationActive={false} dataKey="average" name="Average" fill={SERIES[0]} radius={[0, 4, 4, 0]} maxBarSize={22}>
                        <LabelList dataKey="average" content={<BarValueLabel horizontal />} />
                    </Bar>
                </BarChart>
            </ResponsiveContainer>
        </ChartCard>
    );
}
