import { Download, Eye, History, Trash2, Upload } from 'lucide-react';
import { useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router';
import { ImportStatusBadge } from '../components/common/Badges';
import { Button, ButtonLink } from '../components/common/Button';
import { Card } from '../components/common/Card';
import { DataTable } from '../components/common/DataTable';
import { PageHeader } from '../components/common/PageHeader';
import { Pagination } from '../components/common/Pagination';
import { AsyncContent, EmptyState } from '../components/common/States';
import { useToast } from '../components/common/Toast';
import { DeleteImportDialog } from '../components/imports/DeleteImportDialog';
import { useApi } from '../hooks/useApi';
import { importService } from '../services/importService';
import { downloadFile } from '../utils/download';
import { formatDateTime, formatInteger } from '../utils/format';

export default function ImportHistoryPage() {
    const toast = useToast();
    const navigate = useNavigate();
    const [searchParams, setSearchParams] = useSearchParams();
    const page = Number(searchParams.get('page') ?? 1);
    const state = useApi((signal) => importService.list({ page, per_page: 15 }, signal), [page]);
    const [toDelete, setToDelete] = useState(null);

    const columns = [
        { key: 'id', header: '#', render: (row) => <span className="text-slate-500">#{row.id}</span> },
        {
            key: 'original_filename',
            header: 'File',
            render: (row) => (
                <div className="min-w-0">
                    <p className="max-w-[16rem] truncate font-medium text-slate-900">{row.original_filename}</p>
                    <p className="text-xs text-slate-500">
                        {row.file_type.toUpperCase()} · {row.source === 'upload' ? 'Uploaded' : row.source === 'seeder' ? 'Seeder' : 'Sample'}
                    </p>
                </div>
            ),
        },
        { key: 'status', header: 'Status', render: (row) => <ImportStatusBadge status={row.status} /> },
        { key: 'total', header: 'Rows', align: 'right', render: (row) => formatInteger(row.summary.total_rows) },
        { key: 'imported', header: 'Imported', align: 'right', render: (row) => formatInteger(row.summary.imported_rows) },
        { key: 'rejected', header: 'Rejected', align: 'right', render: (row) => <span className={row.summary.rejected_rows ? 'font-medium text-rose-600' : ''}>{formatInteger(row.summary.rejected_rows)}</span> },
        { key: 'warnings', header: 'Warnings', align: 'right', render: (row) => formatInteger(row.summary.warning_count) },
        { key: 'created_at', header: 'Imported at', render: (row) => <span className="whitespace-nowrap">{formatDateTime(row.created_at)}</span> },
        {
            key: 'actions',
            header: <span className="sr-only">Actions</span>,
            align: 'right',
            render: (row) => (
                <div className="flex justify-end gap-1" onClick={(event) => event.stopPropagation()}>
                    <Button variant="ghost" size="sm" icon={Eye} onClick={() => navigate(`/imports/${row.id}`)} aria-label={`View import #${row.id}`} />
                    <Button
                        variant="ghost"
                        size="sm"
                        icon={Download}
                        onClick={() => downloadFile(importService.errorReportUrl(row.id)).catch((error) => toast.error(error.message))}
                        aria-label={`Download error report for import #${row.id}`}
                    />
                    <Button variant="ghost" size="sm" icon={Trash2} onClick={() => setToDelete(row)} aria-label={`Delete import #${row.id}`} className="hover:text-rose-600" />
                </div>
            ),
        },
    ];

    return (
        <div className="flex flex-col gap-6">
            <PageHeader
                title="Import history"
                description="Every dataset upload is kept as an import batch with its summary and error log. Deleting a batch removes exactly the records it created."
                actions={
                    <ButtonLink to="/upload" icon={Upload}>
                        Upload dataset
                    </ButtonLink>
                }
            />
            <Card>
                <AsyncContent state={state} loadingLabel="Loading import history…">
                    {(response) =>
                        response.data.length === 0 ? (
                            <EmptyState icon={History} title="No imports yet" description="Uploaded datasets will appear here with their validation summary." actions={<ButtonLink to="/upload">Upload a dataset</ButtonLink>} />
                        ) : (
                            <>
                                <DataTable columns={columns} rows={response.data} onRowClick={(row) => navigate(`/imports/${row.id}`)} caption="Import history" />
                                <Pagination meta={response.meta} onPageChange={(next) => setSearchParams({ page: String(next) })} label="imports" />
                            </>
                        )
                    }
                </AsyncContent>
            </Card>
            <DeleteImportDialog batch={toDelete} onClose={() => setToDelete(null)} onDeleted={state.reload} />
        </div>
    );
}
