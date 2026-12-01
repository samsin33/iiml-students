import { useState } from 'react';
import { formatDate, formatNumber, formatPercent, formatSigned } from '../../utils/format';
import { Badge, SeverityBadge, TrendBadge } from '../common/Badges';
import { Card, CardHeader } from '../common/Card';
import { DataTable } from '../common/DataTable';
import { paginate, Pagination } from '../common/Pagination';

function Difference({ value }) {
    if (value === null || value === undefined) {
        return '—';
    }

    return <span className={value >= 0 ? 'text-emerald-700' : 'text-rose-700'}>{formatSigned(value)}</span>;
}

export function SubjectTable({ subjects }) {
    return (
        <Card>
            <CardHeader title="Subject-wise performance" description="Gap = benchmark − subject average (percentage points)." />
            <DataTable
                rowKey="subject_id"
                rows={subjects}
                columns={[
                    { key: 'subject', header: 'Subject', className: 'font-medium text-slate-900' },
                    { key: 'average', header: 'Average', align: 'right', render: (row) => formatPercent(row.average) },
                    { key: 'class_average', header: 'Class avg.', align: 'right', render: (row) => formatPercent(row.class_average) },
                    { key: 'difference_from_class', header: 'vs. class', align: 'right', render: (row) => <Difference value={row.difference_from_class} /> },
                    { key: 'gap', header: 'Gap', align: 'right', render: (row) => (row.gap > 0 ? `${formatNumber(row.gap)} pp` : '—') },
                    { key: 'severity', header: 'Severity', render: (row) => <SeverityBadge severity={row.severity} /> },
                    { key: 'trend', header: 'Trend', render: (row) => <TrendBadge trend={row.trend} /> },
                ]}
            />
        </Card>
    );
}

export function TopicTable({ topics }) {
    return (
        <Card>
            <CardHeader title="Topic-wise performance" description="Weakest topics first. Topic average across all assessments that covered the topic." />
            <DataTable
                rowKey="topic_id"
                rows={topics}
                columns={[
                    { key: 'subject', header: 'Subject' },
                    { key: 'topic', header: 'Topic', className: 'font-medium text-slate-900' },
                    { key: 'average', header: 'Average', align: 'right', render: (row) => formatPercent(row.average) },
                    { key: 'class_average', header: 'Class avg.', align: 'right', render: (row) => formatPercent(row.class_average) },
                    { key: 'gap', header: 'Gap', align: 'right', render: (row) => (row.gap > 0 ? `${formatNumber(row.gap)} pp` : '—') },
                    { key: 'severity', header: 'Severity', render: (row) => <SeverityBadge severity={row.severity} /> },
                    { key: 'assessments', header: 'Assessments', align: 'right' },
                ]}
            />
        </Card>
    );
}

export function AssessmentHistoryTable({ history }) {
    const [page, setPage] = useState(1);
    const { items, meta } = paginate(history, page, 15);

    return (
        <Card>
            <CardHeader title="Assessment history" description="Original marks as uploaded; percentage = score ÷ max score × 100." />
            <DataTable
                dense
                rowKey={(row, index) => `${row.assessment}-${row.subject}-${row.topic}-${index}`}
                rows={items}
                columns={[
                    { key: 'assessment', header: 'Assessment' },
                    { key: 'date', header: 'Date', render: (row) => formatDate(row.date) },
                    { key: 'subject', header: 'Subject' },
                    { key: 'topic', header: 'Topic' },
                    { key: 'score', header: 'Score', align: 'right', render: (row) => `${row.score} / ${row.max_score}` },
                    { key: 'percentage', header: '%', align: 'right', render: (row) => formatPercent(row.percentage) },
                ]}
            />
            <Pagination meta={meta} onPageChange={setPage} label="results" />
        </Card>
    );
}

export function MetricsTable({ metrics, thresholds }) {
    const cell = (value, conflict, threshold) => {
        if (conflict) {
            return <Badge tone="amber">Conflicting values</Badge>;
        }

        if (value === null || value === undefined) {
            return <span className="text-slate-400">Not provided</span>;
        }

        return <span className={value < threshold ? 'font-medium text-rose-700' : ''}>{formatPercent(value)}</span>;
    };

    return (
        <Card>
            <CardHeader title="Attendance and assignment completion" description="Counted once per assessment, even when repeated on several subject rows." />
            <DataTable
                dense
                rowKey="assessment"
                rows={metrics}
                columns={[
                    { key: 'assessment', header: 'Assessment' },
                    { key: 'date', header: 'Date', render: (row) => formatDate(row.date) },
                    { key: 'attendance', header: `Attendance (≥ ${thresholds.attendance_threshold}%)`, align: 'right', render: (row) => cell(row.attendance, row.attendance_conflict, thresholds.attendance_threshold) },
                    { key: 'assignment', header: `Assignments (≥ ${thresholds.assignment_threshold}%)`, align: 'right', render: (row) => cell(row.assignment, row.assignment_conflict, thresholds.assignment_threshold) },
                ]}
            />
        </Card>
    );
}
