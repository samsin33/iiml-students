import { Bar, BarChart, CartesianGrid, LabelList, ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { CHART, SERIES } from '../../utils/colors';
import { formatPercent } from '../../utils/format';
import { ChartCard } from '../common/ChartCard';
import { axisProps, benchmarkLineProps, gridProps } from '../charts/chartTheme';
import { BarValueLabel } from '../charts/BarValueLabel';
import { ChartTooltip } from '../charts/ChartTooltip';

export function ClassComparisonChart({ classes, benchmark }) {
    const subjectNames = [...new Set(classes.flatMap((item) => Object.keys(item.subjects ?? {})))];

    return (
        <ChartCard
            title="Class-wise performance comparison"
            description="Class average = mean of student averages (each student counts once)."
            empty={classes.length === 0}
            legend={[{ label: `Benchmark (${benchmark}%)`, color: CHART.benchmark, type: 'dashed' }]}
            table={{
                columns: [
                    { key: 'class', header: 'Class' },
                    { key: 'average', header: 'Average', align: 'right', render: (row) => formatPercent(row.average) },
                    { key: 'students', header: 'Students', align: 'right' },
                    ...subjectNames.map((name) => ({ key: name, header: name, align: 'right', render: (row) => formatPercent(row.subjects?.[name]) })),
                ],
                rows: classes,
            }}
        >
            <ResponsiveContainer width="100%" height="100%">
                <BarChart data={classes} margin={{ top: 8, right: 8, bottom: 0, left: -16 }}>
                    <CartesianGrid {...gridProps} vertical={false} />
                    <XAxis dataKey="class" {...axisProps} />
                    <YAxis domain={[0, 100]} {...axisProps} tickFormatter={(value) => `${value}%`} />
                    <Tooltip
                        cursor={{ fill: 'rgba(42,120,214,0.06)' }}
                        content={<ChartTooltip footer={(payload) => `${payload[0]?.payload?.students ?? 0} students`} />}
                    />
                    <ReferenceLine y={benchmark} {...benchmarkLineProps} />
                    <Bar isAnimationActive={false} dataKey="average" name="Class average" fill={SERIES[0]} radius={[4, 4, 0, 0]} maxBarSize={24}>
                        <LabelList dataKey="average" content={<BarValueLabel />} />
                    </Bar>
                </BarChart>
            </ResponsiveContainer>
        </ChartCard>
    );
}
