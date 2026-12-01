import { AlertTriangle } from 'lucide-react';
import { Link } from 'react-router';
import { formatNumber, formatPercent } from '../../utils/format';
import { RiskBadge, StatusBadge } from '../common/Badges';
import { DataTable } from '../common/DataTable';

export function StudentTable({ students, sort, onSort }) {
    return (
        <DataTable
            caption="Students"
            sort={sort}
            onSort={onSort}
            rows={students}
            empty="No students match the current search and filters."
            columns={[
                { key: 'student_code', header: 'Student ID', sortable: true, render: (row) => <span className="font-mono text-xs text-slate-600">{row.student_code}</span> },
                {
                    key: 'name',
                    header: 'Name',
                    sortable: true,
                    render: (row) => (
                        <Link to={`/students/${row.id}`} className="inline-flex items-center gap-1.5 font-medium whitespace-nowrap text-slate-900 hover:text-indigo-600">
                            {row.name}
                            {row.requires_attention ? <AlertTriangle className="size-3.5 text-amber-500" aria-label="Requires attention" /> : null}
                        </Link>
                    ),
                },
                { key: 'class', header: 'Class', className: 'whitespace-nowrap', render: (row) => row.class.name },
                { key: 'overall_average', header: 'Overall avg.', sortable: true, align: 'right', render: (row) => formatPercent(row.overall_average) },
                { key: 'attendance_percentage', header: 'Attendance', sortable: true, align: 'right', render: (row) => formatPercent(row.attendance_percentage) },
                { key: 'assignment', header: 'Assignments', align: 'right', render: (row) => formatPercent(row.assignment_completion_percentage) },
                { key: 'risk_score', header: 'Risk score', sortable: true, align: 'right', render: (row) => formatNumber(row.risk_score) },
                { key: 'risk_category', header: 'Risk', render: (row) => <RiskBadge category={row.risk_category} incomplete={row.risk_incomplete} /> },
                { key: 'academic_status', header: 'Academic status', render: (row) => <StatusBadge status={row.academic_status} label={row.academic_status_label} /> },
            ]}
        />
    );
}
