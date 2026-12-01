import { formatNumber, formatPercent } from '../../utils/format';
import { DataTable } from '../common/DataTable';

/**
 * Table of descriptive statistics (count, mean, median, SD, min, Q1, Q3, max) per group.
 */
export function DescriptiveStatsTable({ rows, nameHeader = 'Group', nameKey = 'name', extraColumns = [], unitLabel = 'Results' }) {
    return (
        <DataTable
            dense
            rowKey={(row, index) => row.id ?? index}
            rows={rows}
            columns={[
                { key: nameKey, header: nameHeader, className: 'font-medium text-slate-900' },
                ...extraColumns,
                { key: 'count', header: unitLabel, align: 'right' },
                { key: 'mean', header: 'Mean', align: 'right', render: (row) => formatPercent(row.mean) },
                { key: 'median', header: 'Median', align: 'right', render: (row) => formatPercent(row.median) },
                { key: 'std_dev', header: 'Std dev', align: 'right', render: (row) => formatNumber(row.std_dev) },
                { key: 'min', header: 'Min', align: 'right', render: (row) => formatPercent(row.min) },
                { key: 'q1', header: 'Q1', align: 'right', render: (row) => formatPercent(row.q1) },
                { key: 'q3', header: 'Q3', align: 'right', render: (row) => formatPercent(row.q3) },
                { key: 'max', header: 'Max', align: 'right', render: (row) => formatPercent(row.max) },
            ]}
        />
    );
}

export function StatsSummary({ title, stats, note }) {
    const items = [
        ['Count', stats.count],
        ['Mean', formatPercent(stats.mean)],
        ['Median', formatPercent(stats.median)],
        ['Std dev', formatNumber(stats.std_dev)],
        ['Min', formatPercent(stats.min)],
        ['Q1', formatPercent(stats.q1)],
        ['Q3', formatPercent(stats.q3)],
        ['Max', formatPercent(stats.max)],
    ];

    return (
        <div className="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200/80">
            <p className="text-sm font-semibold text-slate-900">{title}</p>
            {note ? <p className="mt-0.5 text-xs text-slate-500">{note}</p> : null}
            <dl className="mt-3 grid grid-cols-4 gap-3">
                {items.map(([label, value]) => (
                    <div key={label}>
                        <dt className="text-xs text-slate-500">{label}</dt>
                        <dd className="text-sm font-semibold text-slate-900 tabular-nums">{value}</dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}
