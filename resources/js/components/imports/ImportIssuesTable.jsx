import { Badge } from '../common/Badges';
import { DataTable } from '../common/DataTable';

export function ImportIssuesTable({ issues, empty = 'No rejected rows or warnings. Every row was imported.' }) {
    return (
        <DataTable
            dense
            caption="Import issues"
            columns={[
                { key: 'row_number', header: 'Row', render: (row) => (row.row_number ?? <span className="text-slate-400">File</span>) },
                {
                    key: 'severity',
                    header: 'Severity',
                    render: (row) => (
                        <Badge tone={row.severity === 'error' ? 'red' : 'amber'} dot>
                            {row.severity === 'error' ? 'Rejected' : 'Warning'}
                        </Badge>
                    ),
                },
                { key: 'type_label', header: 'Type', className: 'whitespace-nowrap' },
                { key: 'column', header: 'Column', render: (row) => <code className="text-xs text-slate-600">{row.column ?? '—'}</code> },
                { key: 'value', header: 'Value', render: (row) => <span className="font-mono text-xs break-all text-slate-600">{row.value ?? '—'}</span> },
                { key: 'message', header: 'Reason', className: 'min-w-[18rem]' },
            ]}
            rows={issues}
            empty={empty}
        />
    );
}
