import { formatNumber, formatPercent } from '../../utils/format';
import { Badge, SeverityBadge } from '../common/Badges';
import { Card, CardHeader } from '../common/Card';
import { DataTable } from '../common/DataTable';
import { InfoCallout } from '../common/InfoCallout';
import { EmptyState } from '../common/States';

export function LearningGapList({ gaps, benchmark, caveat }) {
    return (
        <Card>
            <CardHeader title="Learning gaps" description={`Topics where this student’s average is below the ${benchmark}% benchmark.`} />
            <div className="flex flex-col gap-3 px-5 py-4">
                <InfoCallout tone="info">{caveat}</InfoCallout>
                {gaps.length === 0 ? (
                    <EmptyState compact title="No learning gaps" description="Every topic average meets the benchmark." />
                ) : (
                    <ul className="flex flex-col gap-3">
                        {gaps.map((gap) => (
                            <li key={gap.topic_id} className="rounded-lg p-3 ring-1 ring-slate-200">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <p className="text-sm font-semibold text-slate-900">
                                        {gap.subject} · {gap.topic}
                                    </p>
                                    <SeverityBadge severity={gap.severity} />
                                </div>
                                <dl className="mt-2 grid grid-cols-2 gap-2 text-xs sm:grid-cols-4">
                                    <div>
                                        <dt className="text-slate-500">Student</dt>
                                        <dd className="font-semibold text-slate-900">{formatPercent(gap.score_percentage)}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-slate-500">Benchmark</dt>
                                        <dd className="font-semibold text-slate-900">{formatPercent(gap.benchmark, 0)}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-slate-500">Class average</dt>
                                        <dd className="font-semibold text-slate-900">{formatPercent(gap.class_average)}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-slate-500">Gap</dt>
                                        <dd className="font-semibold text-slate-900">{formatNumber(gap.gap)} pp</dd>
                                    </div>
                                </dl>
                                <p className="mt-2 text-xs leading-5 text-slate-500">
                                    <span className="font-medium text-slate-600">Evidence: </span>
                                    {gap.evidence}
                                </p>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </Card>
    );
}

export function StudentAnomalies({ anomalies }) {
    const sections = [
        {
            key: 'statistical_outliers',
            title: 'Statistical outliers (vs. peers)',
            columns: [
                { key: 'subject', header: 'Subject' },
                { key: 'assessment', header: 'Assessment' },
                { key: 'percentage', header: 'Score', align: 'right', render: (row) => formatPercent(row.percentage) },
                { key: 'peer_median', header: 'Peer median', align: 'right', render: (row) => formatPercent(row.peer_median) },
                { key: 'direction', header: 'Direction', render: (row) => <Badge tone={row.direction === 'high' ? 'green' : 'amber'}>{row.direction === 'high' ? 'Unusually high (positive)' : 'Unusually low'}</Badge> },
                { key: 'methods', header: 'Method', render: (row) => row.methods.join(' + ') },
            ],
        },
        {
            key: 'sudden_changes',
            title: 'Sudden changes between assessments',
            columns: [
                { key: 'subject', header: 'Subject' },
                { key: 'from', header: 'From → to', render: (row) => `${row.from_assessment} → ${row.to_assessment}` },
                { key: 'change', header: 'Change', align: 'right', render: (row) => <span className={row.change > 0 ? 'text-emerald-700' : 'text-rose-700'}>{row.change > 0 ? '+' : ''}{formatNumber(row.change)} pp</span> },
            ],
        },
        {
            key: 'low_performance',
            title: 'Low performance (benchmark-based)',
            columns: [
                { key: 'subject', header: 'Subject' },
                { key: 'assessment', header: 'Assessment' },
                { key: 'percentage', header: 'Score', align: 'right', render: (row) => formatPercent(row.percentage) },
            ],
        },
        {
            key: 'data_quality',
            title: 'Data quality',
            columns: [
                { key: 'label', header: 'Issue' },
                { key: 'message', header: 'Detail' },
            ],
        },
    ];

    return (
        <Card>
            <CardHeader title="Unusual results and data quality" description="Categories are kept separate: an outlier is not automatically a negative outcome." />
            <div className="flex flex-col gap-5 px-5 py-4">
                {sections.map((section) => (
                    <div key={section.key}>
                        <h3 className="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                            {section.title} ({anomalies[section.key].length})
                        </h3>
                        {anomalies[section.key].length ? (
                            <div className="overflow-hidden rounded-lg ring-1 ring-slate-200">
                                <DataTable dense rows={anomalies[section.key]} columns={section.columns} rowKey={(row, index) => index} />
                            </div>
                        ) : (
                            <p className="text-sm text-slate-500">None detected.</p>
                        )}
                    </div>
                ))}
            </div>
        </Card>
    );
}
