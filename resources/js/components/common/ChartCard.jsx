import { BarChart3, Table2 } from 'lucide-react';
import { useState } from 'react';
import { Card, CardHeader } from './Card';
import { DataTable } from './DataTable';
import { EmptyState } from './States';

/**
 * Chart container with an always-available table view (the accessible twin of every chart),
 * an optional legend for multi-series charts, and an optional footer note.
 */
export function ChartCard({ title, description, legend, table, footer, actions, empty = false, emptyMessage = 'No data for the selected filters.', height = 280, children, className = '' }) {
    const [view, setView] = useState('chart');

    const toggle = table ? (
        <div className="inline-flex rounded-lg bg-slate-100 p-0.5" role="group" aria-label={`${title}: view as`}>
            {[
                ['chart', BarChart3, 'Chart'],
                ['table', Table2, 'Table'],
            ].map(([id, Icon, label]) => (
                <button
                    key={id}
                    type="button"
                    onClick={() => setView(id)}
                    aria-pressed={view === id}
                    className={`inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium ${view === id ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-700'}`}
                >
                    <Icon className="size-3.5" aria-hidden="true" />
                    {label}
                </button>
            ))}
        </div>
    ) : null;

    return (
        <Card className={`flex flex-col ${className}`}>
            <CardHeader title={title} description={description} actions={<>{actions}{toggle}</>} />
            <div className="flex flex-1 flex-col px-5 py-4">
                {empty ? (
                    <EmptyState compact title="Nothing to chart" description={emptyMessage} />
                ) : view === 'table' && table ? (
                    <div className="max-h-[360px] overflow-auto rounded-lg ring-1 ring-slate-100">
                        <DataTable dense columns={table.columns} rows={table.rows} rowKey={(row, index) => index} />
                    </div>
                ) : (
                    <>
                        {legend ? <ChartLegend items={legend} /> : null}
                        <div style={{ height }} className="w-full min-w-0">
                            {children}
                        </div>
                    </>
                )}
                {footer ? <div className="mt-3 text-xs leading-5 text-slate-500">{footer}</div> : null}
            </div>
        </Card>
    );
}

/**
 * Legend: a coloured mark beside text in text colours (labels never wear the series colour).
 */
export function ChartLegend({ items }) {
    return (
        <ul className="mb-3 flex flex-wrap gap-x-4 gap-y-1">
            {items.map((item) => (
                <li key={item.label} className="flex items-center gap-1.5 text-xs text-slate-600">
                    {item.type === 'line' ? (
                        <span className="h-0.5 w-4 rounded" style={{ backgroundColor: item.color }} aria-hidden="true" />
                    ) : item.type === 'dashed' ? (
                        <span className="w-4 border-t-2 border-dashed" style={{ borderColor: item.color }} aria-hidden="true" />
                    ) : (
                        <span className="size-2.5 rounded-sm" style={{ backgroundColor: item.color }} aria-hidden="true" />
                    )}
                    {item.label}
                </li>
            ))}
        </ul>
    );
}
