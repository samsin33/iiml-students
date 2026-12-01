import { AlertTriangle, BookOpen, CalendarCheck, ClipboardList, FileDown, Gauge, School, ShieldAlert, Upload, Users } from 'lucide-react';
import { useState } from 'react';
import { Button, ButtonLink } from '../components/common/Button';
import { FilterBar } from '../components/common/FilterBar';
import { KpiCard } from '../components/common/KpiCard';
import { PageHeader } from '../components/common/PageHeader';
import { AsyncContent, EmptyState } from '../components/common/States';
import { useToast } from '../components/common/Toast';
import { AssessmentTrendChart } from '../components/dashboard/AssessmentTrendChart';
import { AttendanceScatterChart } from '../components/dashboard/AttendanceScatterChart';
import { ClassComparisonChart } from '../components/dashboard/ClassComparisonChart';
import { PerformanceDistributionChart } from '../components/dashboard/PerformanceDistributionChart';
import { RiskDistribution } from '../components/dashboard/RiskDistribution';
import { SubjectAverageChart } from '../components/dashboard/SubjectAverageChart';
import { SubjectGapChart } from '../components/dashboard/SubjectGapChart';
import { SubjectRanking } from '../components/dashboard/SubjectRanking';
import { NoDataState } from '../components/imports/NoDataState';
import { useApi } from '../hooks/useApi';
import { useLookups } from '../hooks/useLookups';
import { useUrlFilters } from '../hooks/useUrlFilters';
import { dashboardService } from '../services/dashboardService';
import { reportService } from '../services/reportService';
import { FILTER_KEYS } from '../utils/constants';
import { formatInteger, formatPercent } from '../utils/format';

function KpiGrid({ kpis, benchmark }) {
    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard label="Total students" value={formatInteger(kpis.total_students)} icon={Users} hint={`${formatInteger(kpis.total_results)} topic-level results`} />
            <KpiCard label="Total classes" value={formatInteger(kpis.total_classes)} icon={School} />
            <KpiCard label="Total subjects" value={formatInteger(kpis.total_subjects)} icon={BookOpen} />
            <KpiCard label="Total assessments" value={formatInteger(kpis.total_assessments)} icon={ClipboardList} />
            <KpiCard
                label="Average student performance"
                value={formatPercent(kpis.average_performance)}
                icon={Gauge}
                tone={kpis.average_performance >= benchmark ? 'good' : 'warning'}
                hint={`Benchmark ${benchmark}%`}
                info="Mean of student overall averages, so every student counts once."
            />
            <KpiCard
                label="Students requiring attention"
                value={formatInteger(kpis.students_requiring_attention)}
                icon={AlertTriangle}
                tone="warning"
                info="Moderate or high risk, a declining trend, or at least one topic in the high-severity gap band."
            />
            <KpiCard label="High-risk students" value={formatInteger(kpis.high_risk_students)} icon={ShieldAlert} tone="critical" info="Rule-based risk score in the High category (not a predictive model)." />
            <KpiCard
                label="Average attendance"
                value={formatPercent(kpis.average_attendance)}
                icon={CalendarCheck}
                tone="neutral"
                hint={`${formatInteger(kpis.students_with_attendance)} of ${formatInteger(kpis.total_students)} students have data`}
                info="Attendance is counted once per student and assessment, even when repeated on several subject rows."
            />
        </div>
    );
}

export default function DashboardPage() {
    const toast = useToast();
    const { refresh } = useLookups();
    const { filters, setFilters, resetFilters, activeCount } = useUrlFilters(FILTER_KEYS);
    const state = useApi((signal) => dashboardService.get(filters, signal), [JSON.stringify(filters)]);
    const [downloading, setDownloading] = useState(false);

    const downloadReport = async () => {
        setDownloading(true);

        try {
            await reportService.download('/reports/overview', filters, 'pdf');
            toast.success('The overall performance report was downloaded.');
        } catch (error) {
            toast.error(error.message);
        } finally {
            setDownloading(false);
        }
    };

    return (
        <div className="flex flex-col gap-6">
            <PageHeader
                title="Dashboard"
                description="Academic performance at a glance. Every figure is calculated from the imported data for the filters below."
                actions={
                    <>
                        <Button variant="secondary" icon={FileDown} onClick={downloadReport} loading={downloading} disabled={state.data?.has_data === false}>
                            Overview report
                        </Button>
                        <ButtonLink to="/upload" icon={Upload}>
                            Upload dataset
                        </ButtonLink>
                    </>
                }
            />

            <AsyncContent state={state} loadingLabel="Calculating dashboard…" errorTitle="The dashboard could not be loaded">
                {(data) =>
                    !data.has_data ? (
                        <NoDataState
                            onImported={() => {
                                refresh();
                                state.reload();
                            }}
                        />
                    ) : (
                        <div className="flex flex-col gap-6">
                            <FilterBar filters={filters} setFilters={setFilters} resetFilters={resetFilters} activeCount={activeCount} />
                            {data.filtered_empty ? (
                                <EmptyState title="No results match these filters" description="Try a wider date range or a different class, subject or assessment." actions={<Button onClick={resetFilters}>Reset filters</Button>} />
                            ) : (
                                <>
                                    <KpiGrid kpis={data.kpis} benchmark={data.benchmark} />
                                    <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
                                        <PerformanceDistributionChart bins={data.charts.performance_distribution} />
                                        <SubjectAverageChart subjects={data.charts.subject_averages} benchmark={data.benchmark} />
                                        <ClassComparisonChart classes={data.charts.class_comparison} benchmark={data.benchmark} />
                                        <AssessmentTrendChart points={data.charts.assessment_trend} benchmark={data.benchmark} />
                                        <AttendanceScatterChart correlation={data.charts.attendance_vs_performance} benchmark={data.benchmark} threshold={data.charts.attendance_vs_performance.threshold} />
                                        <SubjectGapChart gaps={data.charts.subject_gaps} />
                                        <RiskDistribution categories={data.charts.risk_distribution} />
                                        <SubjectRanking ranking={data.charts.subject_ranking} />
                                    </div>
                                </>
                            )}
                        </div>
                    )
                }
            </AsyncContent>
        </div>
    );
}
