import { ArrowLeft, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useNavigate, useParams } from 'react-router';
import { Button, ButtonLink } from '../components/common/Button';
import { Card, CardHeader } from '../components/common/Card';
import { Select } from '../components/common/Fields';
import { PageHeader } from '../components/common/PageHeader';
import { Pagination } from '../components/common/Pagination';
import { AsyncContent } from '../components/common/States';
import { useToast } from '../components/common/Toast';
import { DeleteImportDialog } from '../components/imports/DeleteImportDialog';
import { ImportIssuesTable } from '../components/imports/ImportIssuesTable';
import { ImportSummary } from '../components/imports/ImportSummary';
import { useApi } from '../hooks/useApi';
import { useLookups } from '../hooks/useLookups';
import { importService } from '../services/importService';
import { downloadFile } from '../utils/download';

const ISSUE_TYPES = [
    'missing_column', 'unknown_column', 'missing_value', 'invalid_value', 'invalid_type', 'invalid_date', 'invalid_score', 'zero_max_score',
    'score_exceeds_max', 'percentage_out_of_range', 'duplicate_in_file', 'duplicate_existing', 'student_conflict', 'metric_conflict', 'missing_metric', 'file_error',
];

function IssuesCard({ batchId }) {
    const [severity, setSeverity] = useState('');
    const [type, setType] = useState('');
    const [page, setPage] = useState(1);
    const state = useApi((signal) => importService.issues(batchId, { severity, type, page, per_page: 25 }, signal), [batchId, severity, type, page]);

    return (
        <Card>
            <CardHeader
                title="Rejected rows and warnings"
                description={state.data ? `${state.data.meta.counts.errors} error(s) · ${state.data.meta.counts.warnings} warning(s)` : 'Row numbers refer to the uploaded spreadsheet (header = row 1).'}
                actions={
                    <div className="flex gap-2">
                        <Select label="Severity" hideLabel value={severity} onChange={(value) => { setSeverity(value); setPage(1); }} options={[{ value: 'error', label: 'Rejected rows' }, { value: 'warning', label: 'Warnings' }]} placeholder="All severities" />
                        <Select label="Issue type" hideLabel value={type} onChange={(value) => { setType(value); setPage(1); }} options={ISSUE_TYPES.map((item) => ({ value: item, label: item.replace(/_/g, ' ') }))} placeholder="All types" />
                    </div>
                }
            />
            <AsyncContent state={state} loadingLabel="Loading issues…">
                {(response) => (
                    <>
                        <ImportIssuesTable issues={response.data} empty={severity || type ? 'No issues match these filters.' : undefined} />
                        <Pagination meta={response.meta} onPageChange={setPage} label="issues" />
                    </>
                )}
            </AsyncContent>
        </Card>
    );
}

export default function ImportDetailPage() {
    const { id } = useParams();
    const navigate = useNavigate();
    const toast = useToast();
    const { refresh } = useLookups();
    const state = useApi((signal) => importService.show(id, signal), [id]);
    const [deleting, setDeleting] = useState(null);

    return (
        <div className="flex flex-col gap-6">
            <PageHeader
                title={`Import #${id}`}
                description="Validation summary, data-quality warnings and rejected rows for this upload."
                actions={
                    <>
                        <ButtonLink to="/imports" variant="ghost" icon={ArrowLeft}>
                            All imports
                        </ButtonLink>
                        {state.data ? (
                            <Button variant="danger" icon={Trash2} onClick={() => setDeleting(state.data)}>
                                Delete import
                            </Button>
                        ) : null}
                    </>
                }
            />
            <AsyncContent state={state} loadingLabel="Loading import…" errorTitle="This import could not be loaded">
                {(batch) => (
                    <div className="flex flex-col gap-6">
                        <ImportSummary batch={batch} showDetailsLink={false} onDownloadErrors={() => downloadFile(importService.errorReportUrl(batch.id)).catch((error) => toast.error(error.message))} />
                        {batch.details?.unknown_columns?.length ? (
                            <p className="text-xs text-slate-500">Ignored columns: {batch.details.unknown_columns.join(', ')}</p>
                        ) : null}
                        <IssuesCard batchId={batch.id} />
                    </div>
                )}
            </AsyncContent>
            <DeleteImportDialog
                batch={deleting}
                onClose={() => setDeleting(null)}
                onDeleted={() => {
                    refresh();
                    navigate('/imports');
                }}
            />
        </div>
    );
}
