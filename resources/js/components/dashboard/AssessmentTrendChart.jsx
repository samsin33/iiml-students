import { CartesianGrid, Line, LineChart, ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { useLookups } from '../../hooks/useLookups';
import { CHART, colorForEntity } from '../../utils/colors';
import { formatDate, formatPercent } from '../../utils/format';
import { ChartCard } from '../common/ChartCard';
import { axisProps, benchmarkLineProps, gridProps, percentDomain, percentTicks } from '../charts/chartTheme';
import { ChartTooltip } from '../charts/ChartTooltip';

/**
 * Chronological assessment averages: all students (dark) plus one line per class (entity colours).
 */
export function AssessmentTrendChart({ points, benchmark, groupKey = 'by_class', title = 'Assessment-wise performance trend', description = 'Average score per assessment in date order. Describes past results only.' }) {
    const { classNames, subjectNames } = useLookups();
    const entityNames = groupKey === 'by_subject' ? subjectNames : classNames;
    const groups = [...new Set(points.flatMap((point) => Object.keys(point[groupKey] ?? {})))].sort((a, b) => entityNames.indexOf(a) - entityNames.indexOf(b));
    const data = points.map((point) => ({ label: point.label, date: point.date, average: point.average, ...point[groupKey] }));
    const values = data.flatMap((row) => [row.average, ...groups.map((group) => row[group])]);
    const showGroups = groups.length > 1;

    const legend = [
        { label: 'All students', color: CHART.primary, type: 'line' },
        ...(showGroups ? groups.map((group) => ({ label: group, color: colorForEntity(group, entityNames), type: 'line' })) : []),
        { label: `Benchmark (${benchmark}%)`, color: CHART.benchmark, type: 'dashed' },
    ];

    return (
        <ChartCard
            title={title}
            description={description}
            empty={points.length === 0}
            legend={legend}
            table={{
                columns: [
                    { key: 'label', header: 'Assessment' },
                    { key: 'date', header: 'Date', render: (row) => formatDate(row.date) },
                    { key: 'average', header: 'All students', align: 'right', render: (row) => formatPercent(row.average) },
                    ...groups.map((group) => ({ key: group, header: group, align: 'right', render: (row) => formatPercent(row[group]) })),
                ],
                rows: data,
            }}
        >
            <ResponsiveContainer width="100%" height="100%">
                <LineChart data={data} margin={{ top: 8, right: 16, bottom: 0, left: -16 }}>
                    <CartesianGrid {...gridProps} vertical={false} />
                    <XAxis dataKey="label" {...axisProps} interval={0} padding={{ left: 24, right: 24 }} tick={{ ...axisProps.tick, fontSize: 11 }} />
                    <YAxis domain={percentDomain(values, [benchmark])} ticks={percentTicks(percentDomain(values, [benchmark]))} {...axisProps} tickFormatter={(value) => `${value}%`} />
                    <Tooltip content={<ChartTooltip labelFormatter={(label, payload) => `${label} · ${formatDate(payload[0]?.payload?.date)}`} />} />
                    <ReferenceLine y={benchmark} {...benchmarkLineProps} />
                    {showGroups
                        ? groups.map((group) => (
                              <Line isAnimationActive={false}
                                  key={group}
                                  type="monotone"
                                  dataKey={group}
                                  name={group}
                                  stroke={colorForEntity(group, entityNames)}
                                  strokeWidth={2}
                                  dot={{ r: 4, strokeWidth: 2, stroke: CHART.surface, fill: colorForEntity(group, entityNames) }}
                                  activeDot={{ r: 5, strokeWidth: 2, stroke: CHART.surface }}
                                  connectNulls
                              />
                          ))
                        : null}
                    <Line isAnimationActive={false}
                        type="monotone"
                        dataKey="average"
                        name="All students"
                        stroke={CHART.primary}
                        strokeWidth={2}
                        dot={{ r: 4, strokeWidth: 2, stroke: CHART.surface, fill: CHART.primary }}
                        activeDot={{ r: 5, strokeWidth: 2, stroke: CHART.surface }}
                    />
                </LineChart>
            </ResponsiveContainer>
        </ChartCard>
    );
}
