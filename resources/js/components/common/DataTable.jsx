import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';

/**
 * Accessible data table with optional server- or client-driven sorting.
 *
 * columns: [{ key, header, render?(row), sortable?, align?: 'right'|'left', className? }]
 */
export function DataTable({ columns, rows, rowKey = 'id', sort, onSort, empty = 'No records to show.', dense = false, caption, onRowClick }) {
    const cellPadding = dense ? 'px-3 py-2' : 'px-4 py-3';

    return (
        <div className="overflow-x-auto">
            <table className="min-w-full divide-y divide-slate-100 text-sm">
                {caption ? <caption className="sr-only">{caption}</caption> : null}
                <thead className="bg-slate-50/80">
                    <tr>
                        {columns.map((column) => {
                            const active = sort?.key === column.key;
                            const ariaSort = active ? (sort.direction === 'asc' ? 'ascending' : 'descending') : undefined;

                            return (
                                <th
                                    key={column.key}
                                    scope="col"
                                    aria-sort={ariaSort}
                                    className={`${cellPadding} text-xs font-semibold tracking-wide whitespace-nowrap text-slate-500 uppercase ${column.align === 'right' ? 'text-right' : 'text-left'}`}
                                >
                                    {column.sortable && onSort ? (
                                        <button
                                            type="button"
                                            onClick={() => onSort(column.key)}
                                            className={`inline-flex items-center gap-1 uppercase hover:text-slate-800 ${active ? 'text-slate-800' : ''}`}
                                        >
                                            {column.header}
                                            {active ? (
                                                sort.direction === 'asc' ? <ArrowUp className="size-3" aria-hidden="true" /> : <ArrowDown className="size-3" aria-hidden="true" />
                                            ) : (
                                                <ArrowUpDown className="size-3 opacity-40" aria-hidden="true" />
                                            )}
                                        </button>
                                    ) : (
                                        column.header
                                    )}
                                </th>
                            );
                        })}
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 bg-white">
                    {rows.length === 0 ? (
                        <tr>
                            <td colSpan={columns.length} className="px-4 py-10 text-center text-sm text-slate-500">
                                {empty}
                            </td>
                        </tr>
                    ) : (
                        rows.map((row, index) => (
                            <tr
                                key={typeof rowKey === 'function' ? rowKey(row, index) : (row[rowKey] ?? index)}
                                className={onRowClick ? 'cursor-pointer hover:bg-indigo-50/40' : 'hover:bg-slate-50/60'}
                                onClick={onRowClick ? () => onRowClick(row) : undefined}
                            >
                                {columns.map((column) => (
                                    <td key={column.key} className={`${cellPadding} align-top text-slate-700 ${column.align === 'right' ? 'text-right tabular-nums' : ''} ${column.className ?? ''}`}>
                                        {column.render ? column.render(row) : (row[column.key] ?? '—')}
                                    </td>
                                ))}
                            </tr>
                        ))
                    )}
                </tbody>
            </table>
        </div>
    );
}
