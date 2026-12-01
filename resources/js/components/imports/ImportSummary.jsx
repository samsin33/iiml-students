import { AlertTriangle, CheckCircle2, Copy, Download, ExternalLink, FileWarning, Rows3, XCircle } from 'lucide-react';
import { formatBytes, formatDateTime, formatInteger } from '../../utils/format';
import { ImportStatusBadge } from '../common/Badges';
import { Button, ButtonLink } from '../common/Button';
import { Card, CardHeader } from '../common/Card';
import { InfoCallout } from '../common/InfoCallout';

function Stat({ label, value, icon: Icon, tone }) {
    const tones = {
        neutral: 'text-slate-500',
        good: 'text-emerald-600',
        bad: 'text-rose-600',
        warning: 'text-amber-600',
    };

    return (
        <div className="rounded-lg bg-slate-50 p-3 ring-1 ring-slate-100">
            <p className="flex items-center gap-1.5 text-xs font-medium text-slate-500">
                <Icon className={`size-3.5 ${tones[tone]}`} aria-hidden="true" />
                {label}
            </p>
            <p className="mt-1 text-xl font-semibold text-slate-900">{formatInteger(value)}</p>
        </div>
    );
}

/**
 * The outcome of one import: totals, rejections, warnings and what was created.
 */
export function ImportSummary({ batch, onDownloadErrors, showDetailsLink = true, message }) {
    const summary = batch.summary;
    const details = batch.details ?? {};
    const failed = batch.status === 'failed';

    return (
        <Card>
            <CardHeader
                title={`Import #${batch.id}: ${batch.original_filename}`}
                description={`${batch.file_type.toUpperCase()} · ${formatBytes(batch.file_size)} · ${formatDateTime(batch.completed_at ?? batch.created_at)}`}
                actions={
                    <>
                        <ImportStatusBadge status={batch.status} />
                        {summary.rejected_rows + summary.warning_count > 0 || failed ? (
                            <Button variant="secondary" size="sm" icon={Download} onClick={onDownloadErrors}>
                                Error report
                            </Button>
                        ) : null}
                        {showDetailsLink ? (
                            <ButtonLink to={`/imports/${batch.id}`} variant="ghost" size="sm" icon={ExternalLink}>
                                Details
                            </ButtonLink>
                        ) : null}
                    </>
                }
            />
            <div className="flex flex-col gap-4 px-5 py-4">
                {message ? <p className="text-sm text-slate-600">{message}</p> : null}
                {failed ? (
                    <InfoCallout tone="warning" title="The file could not be imported">
                        {batch.failure_reason} No records were stored. Fix the file and upload it again.
                    </InfoCallout>
                ) : (
                    <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                        <Stat label="Total uploaded rows" value={summary.total_rows} icon={Rows3} tone="neutral" />
                        <Stat label="Imported records" value={summary.imported_rows} icon={CheckCircle2} tone="good" />
                        <Stat label="Rejected rows" value={summary.rejected_rows} icon={XCircle} tone="bad" />
                        <Stat label="Duplicate records" value={summary.duplicate_rows} icon={Copy} tone="warning" />
                        <Stat label="Missing-value warnings" value={summary.missing_value_warnings} icon={AlertTriangle} tone="warning" />
                        <Stat label="Invalid data records" value={summary.invalid_rows} icon={FileWarning} tone="bad" />
                    </div>
                )}
                {!failed ? (
                    <dl className="grid grid-cols-2 gap-x-6 gap-y-1 text-xs text-slate-500 sm:grid-cols-4">
                        <div>
                            <dt className="inline">Students created: </dt>
                            <dd className="inline font-medium text-slate-700">{formatInteger(details.students_created ?? 0)}</dd>
                        </div>
                        <div>
                            <dt className="inline">Assessments created: </dt>
                            <dd className="inline font-medium text-slate-700">{formatInteger(details.assessments_created ?? 0)}</dd>
                        </div>
                        <div>
                            <dt className="inline">Metric conflicts: </dt>
                            <dd className="inline font-medium text-slate-700">{formatInteger(details.metric_conflicts ?? 0)}</dd>
                        </div>
                        <div>
                            <dt className="inline">Blank rows skipped: </dt>
                            <dd className="inline font-medium text-slate-700">{formatInteger(summary.blank_rows)}</dd>
                        </div>
                    </dl>
                ) : null}
            </div>
        </Card>
    );
}
