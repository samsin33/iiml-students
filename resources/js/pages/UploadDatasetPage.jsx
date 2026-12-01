import { CheckCircle2, Database, Download, Upload } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '../components/common/Badges';
import { Button } from '../components/common/Button';
import { Card, CardHeader } from '../components/common/Card';
import { InfoCallout } from '../components/common/InfoCallout';
import { PageHeader } from '../components/common/PageHeader';
import { useToast } from '../components/common/Toast';
import { FileDropzone } from '../components/imports/FileDropzone';
import { ImportIssuesTable } from '../components/imports/ImportIssuesTable';
import { ImportSummary } from '../components/imports/ImportSummary';
import { useLookups } from '../hooks/useLookups';
import { importService } from '../services/importService';
import { downloadFile } from '../utils/download';

const DOWNLOADS = [
    { dataset: 'template', label: 'Dataset template', description: 'Headers and fictional example rows.' },
    { dataset: 'sample', label: 'Sample dataset', description: '36 synthetic students, 1,728 rows.' },
    { dataset: 'invalid', label: 'Invalid test data', description: 'One row per validation rule, with notes.', formats: ['csv'] },
];

function DatasetFormat({ columns }) {
    return (
        <ul className="divide-y divide-slate-100">
            {columns.map((column) => (
                <li key={column.name} className="flex flex-col gap-1 py-2.5">
                    <div className="flex items-center gap-2">
                        <code className="text-xs font-semibold text-slate-800">{column.name}</code>
                        <Badge tone={column.required ? 'indigo' : 'gray'}>{column.required ? 'Required' : 'Optional'}</Badge>
                    </div>
                    <p className="text-xs leading-5 text-slate-500">{column.description}</p>
                </li>
            ))}
        </ul>
    );
}

export default function UploadDatasetPage() {
    const toast = useToast();
    const { lookups, refresh } = useLookups();
    const [file, setFile] = useState(null);
    const [progress, setProgress] = useState(0);
    const [uploading, setUploading] = useState(false);
    const [importingSample, setImportingSample] = useState(false);
    const [result, setResult] = useState(null);
    const limits = lookups?.import;

    const handleResult = (response) => {
        setResult(response);
        refresh();

        if (response.data.status === 'failed') {
            toast.error(response.message);
        } else {
            toast.success(response.message, { title: 'Import processed' });
        }
    };

    const upload = async () => {
        if (!file) {
            return;
        }

        setUploading(true);
        setProgress(0);

        try {
            handleResult(await importService.upload(file, setProgress));
            setFile(null);
        } catch (error) {
            if (error.status === 422 && error.data?.data) {
                handleResult(error.data);
            } else {
                const fieldError = error.errors?.file?.[0];
                toast.error(fieldError ?? error.message, { title: 'Upload failed' });
            }
        } finally {
            setUploading(false);
        }
    };

    const importSample = async () => {
        setImportingSample(true);

        try {
            handleResult(await importService.importSample());
        } catch (error) {
            toast.error(error.message, { title: 'Sample import failed' });
        } finally {
            setImportingSample(false);
        }
    };

    const download = (path, params) => downloadFile(path, params).catch((error) => toast.error(error.message));

    return (
        <div className="flex flex-col gap-6">
            <PageHeader
                title="Upload dataset"
                description="Import student performance data from CSV or XLSX. Every row is validated: invalid rows are rejected and reported with their row number, never silently changed."
            />

            <div className="grid grid-cols-1 gap-6 xl:grid-cols-3">
                <div className="flex flex-col gap-6 xl:col-span-2">
                    <Card>
                        <CardHeader title="Choose a file" description="One row = one student’s result for one topic in one assessment." icon={Upload} />
                        <div className="flex flex-col gap-4 px-5 py-4">
                            <FileDropzone file={file} onChange={setFile} maxSizeKb={limits?.max_file_size_kb ?? 10240} accepted={limits?.accepted_extensions ?? ['csv', 'xlsx']} disabled={uploading} />
                            {uploading ? (
                                <div className="flex flex-col gap-1" role="status" aria-live="polite">
                                    <div className="h-2 overflow-hidden rounded-full bg-slate-100">
                                        <div className="h-2 rounded-full bg-indigo-500 transition-all" style={{ width: `${progress}%` }} />
                                    </div>
                                    <p className="text-xs text-slate-500">{progress < 100 ? `Uploading… ${progress}%` : 'Validating rows and calculating analytics…'}</p>
                                </div>
                            ) : null}
                            <div className="flex flex-wrap items-center gap-2">
                                <Button icon={Upload} onClick={upload} disabled={!file} loading={uploading}>
                                    Validate and import
                                </Button>
                                <Button variant="secondary" icon={Database} onClick={importSample} loading={importingSample} disabled={uploading}>
                                    Import sample dataset
                                </Button>
                            </div>
                        </div>
                    </Card>

                    {result ? (
                        <>
                            <ImportSummary batch={result.data} message={result.message} onDownloadErrors={() => download(importService.errorReportUrl(result.data.id))} />
                            {result.data.error_preview?.length ? (
                                <Card>
                                    <CardHeader
                                        title="Rejected rows and warnings"
                                        description={`First ${result.data.error_preview.length} issues. Download the error report for the complete list.`}
                                    />
                                    <ImportIssuesTable issues={result.data.error_preview} />
                                </Card>
                            ) : (
                                <InfoCallout tone="safe" title="All rows imported">
                                    No rows were rejected and no warnings were raised.
                                </InfoCallout>
                            )}
                        </>
                    ) : null}
                </div>

                <div className="flex flex-col gap-6">
                    <Card>
                        <CardHeader title="Templates and sample data" icon={Download} />
                        <ul className="flex flex-col gap-3 px-5 py-4">
                            {DOWNLOADS.map((item) => (
                                <li key={item.dataset} className="flex items-center justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="text-sm font-medium text-slate-800">{item.label}</p>
                                        <p className="text-xs text-slate-500">{item.description}</p>
                                    </div>
                                    <div className="flex gap-1">
                                        {(item.formats ?? ['csv', 'xlsx']).map((format) => (
                                            <Button key={format} variant="secondary" size="sm" onClick={() => download(`/datasets/${item.dataset}`, { format })} aria-label={`Download ${item.label} as ${format.toUpperCase()}`}>
                                                {format.toUpperCase()}
                                            </Button>
                                        ))}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </Card>

                    <Card>
                        <CardHeader title="Dataset format" description="Headers are matched case-insensitively (e.g. “Student ID” works)." />
                        <div className="px-5 pb-2">
                            <DatasetFormat columns={limits?.columns ?? []} />
                        </div>
                    </Card>

                    <InfoCallout tone="method" title="Validation and duplicate rules">
                        <ul className="mt-1 list-disc space-y-1 pl-4 text-xs leading-5">
                            <li>A record is identified by student_id + assessment (name and date) + subject + topic. Duplicates are rejected, never overwritten.</li>
                            <li>Re-uploading an identical file is refused. To replace data, delete the earlier import first.</li>
                            <li>Scores must be numbers between 0 and max_score; max_score must be greater than zero.</li>
                            <li>Attendance and assignment completion are stored once per student and assessment. Conflicting repeated values are flagged and treated as unavailable.</li>
                            <li>Dates use YYYY-MM-DD and cannot be in the future.</li>
                        </ul>
                    </InfoCallout>

                    <InfoCallout tone="safe" title="Privacy">
                        <span className="text-xs leading-5">
                            Uploaded files are stored privately on the server. Names and student IDs are never sent to the AI provider. <CheckCircle2 className="inline size-3" aria-hidden="true" />
                        </span>
                    </InfoCallout>
                </div>
            </div>
        </div>
    );
}
