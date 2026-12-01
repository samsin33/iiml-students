import { AlertTriangle, ArrowLeft, BookOpen, CalendarCheck, ClipboardList, FileDown, Gauge, History, LayoutGrid, ShieldAlert, Sparkles, Target } from 'lucide-react';
import { useState } from 'react';
import { useParams, useSearchParams } from 'react-router';
import { RecommendationView } from '../components/ai/RecommendationView';
import { RecommendationPanel } from '../components/ai/RecommendationPanel';
import { AttentionBadge, RiskBadge, StatusBadge, TrendBadge } from '../components/common/Badges';
import { Button, ButtonLink } from '../components/common/Button';
import { Card, CardHeader } from '../components/common/Card';
import { InfoCallout } from '../components/common/InfoCallout';
import { KpiCard } from '../components/common/KpiCard';
import { PageHeader } from '../components/common/PageHeader';
import { AsyncContent } from '../components/common/States';
import { Tabs } from '../components/common/Tabs';
import { useToast } from '../components/common/Toast';
import { RiskBreakdown } from '../components/students/RiskBreakdown';
import { StudentTrendChart, SubjectComparisonChart, SubjectTrendChart } from '../components/students/StudentCharts';
import { LearningGapList, StudentAnomalies } from '../components/students/StudentGaps';
import { AssessmentHistoryTable, MetricsTable, SubjectTable, TopicTable } from '../components/students/StudentTables';
import { useApi } from '../hooks/useApi';
import { aiService } from '../services/aiService';
import { reportService } from '../services/reportService';
import { studentService } from '../services/studentService';
import { formatNumber, formatPercent, formatSigned } from '../utils/format';

const TABS = [
    { id: 'overview', label: 'Overview', icon: LayoutGrid },
    { id: 'subjects', label: 'Subjects & topics', icon: BookOpen },
    { id: 'history', label: 'History', icon: History },
    { id: 'gaps', label: 'Learning gaps', icon: Target },
    { id: 'risk', label: 'Risk analysis', icon: ShieldAlert },
    { id: 'ai', label: 'AI recommendations', icon: Sparkles },
];

function ReportButtons({ studentId }) {
    const toast = useToast();
    const [busy, setBusy] = useState(null);

    const download = async (format) => {
        setBusy(format);

        try {
            await reportService.download(`/reports/students/${studentId}`, {}, format);
            toast.success(`Student report (${format.toUpperCase()}) downloaded.`);
        } catch (error) {
            toast.error(error.message);
        } finally {
            setBusy(null);
        }
    };

    return (
        <>
            <Button variant="secondary" icon={FileDown} onClick={() => download('pdf')} loading={busy === 'pdf'} disabled={busy !== null}>
                PDF report
            </Button>
            <Button variant="secondary" icon={FileDown} onClick={() => download('csv')} loading={busy === 'csv'} disabled={busy !== null}>
                CSV
            </Button>
        </>
    );
}

function Overview({ summary, performance }) {
    const snapshot = summary.snapshot;

    return (
        <div className="flex flex-col gap-6">
            {snapshot.requires_attention ? (
                <InfoCallout tone="warning" title="Why this student is flagged for attention">
                    <ul className="list-disc pl-4">
                        {snapshot.attention_reasons.map((reason) => (
                            <li key={reason}>{reason}</li>
                        ))}
                    </ul>
                </InfoCallout>
            ) : null}
            <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
                <SubjectComparisonChart subjects={performance.subjects} benchmark={performance.benchmark} />
                <StudentTrendChart series={performance.overall_series} benchmark={performance.benchmark} />
            </div>
            <InfoCallout tone="method" title={`Trend: ${performance.trend.label}`}>
                {performance.trend.explanation}
                {performance.trend.slope !== null ? ` Least-squares slope: ${formatSigned(performance.trend.slope)} per assessment.` : ''} Trends describe past results only; no prediction is made.
            </InfoCallout>
        </div>
    );
}

export default function StudentDetailPage() {
    const { id } = useParams();
    const [searchParams, setSearchParams] = useSearchParams();
    const tab = searchParams.get('tab') ?? 'overview';
    const summary = useApi((signal) => studentService.show(id, signal), [id]);
    const performance = useApi((signal) => studentService.performance(id, signal), [id]);

    const setTab = (next) => setSearchParams({ tab: next }, { replace: true });

    return (
        <div className="flex flex-col gap-6">
            <AsyncContent state={summary} loadingLabel="Loading student…" errorTitle="This student could not be loaded">
                {(student) => {
                    const snapshot = student.snapshot;

                    return (
                        <div className="flex flex-col gap-6">
                            <PageHeader
                                eyebrow={`${student.student_code} · ${student.class.name}`}
                                title={student.name}
                                actions={
                                    <>
                                        <ButtonLink to="/students" variant="ghost" icon={ArrowLeft}>
                                            Students
                                        </ButtonLink>
                                        <ReportButtons studentId={student.id} />
                                    </>
                                }
                            >
                                {snapshot ? (
                                    <div className="mt-3 flex flex-wrap items-center gap-2">
                                        <StatusBadge status={snapshot.academic_status} label={snapshot.academic_status_label} />
                                        <RiskBadge category={snapshot.risk_category} incomplete={snapshot.is_incomplete} />
                                        <TrendBadge trend={snapshot.trend} />
                                        {snapshot.requires_attention ? <AttentionBadge /> : null}
                                    </div>
                                ) : null}
                            </PageHeader>

                            {snapshot ? (
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                                    <KpiCard
                                        label="Overall average"
                                        value={formatPercent(snapshot.overall_average)}
                                        icon={Gauge}
                                        tone={snapshot.overall_average >= student.thresholds.academic_benchmark ? 'good' : 'warning'}
                                        hint={`Class ${formatPercent(student.class_average)} (${formatSigned(student.difference_from_class)})`}
                                    />
                                    <KpiCard
                                        label="Attendance"
                                        value={formatPercent(snapshot.attendance_percentage)}
                                        icon={CalendarCheck}
                                        tone={snapshot.attendance_percentage === null ? 'neutral' : snapshot.attendance_percentage >= student.thresholds.attendance_threshold ? 'good' : 'warning'}
                                        hint={snapshot.attendance_percentage === null ? 'No data: excluded from risk' : `Threshold ${student.thresholds.attendance_threshold}%`}
                                    />
                                    <KpiCard
                                        label="Assignment completion"
                                        value={formatPercent(snapshot.assignment_completion_percentage)}
                                        icon={ClipboardList}
                                        tone={snapshot.assignment_completion_percentage === null ? 'neutral' : snapshot.assignment_completion_percentage >= student.thresholds.assignment_threshold ? 'good' : 'warning'}
                                        hint={snapshot.assignment_completion_percentage === null ? 'No data: excluded from risk' : `Threshold ${student.thresholds.assignment_threshold}%`}
                                    />
                                    <KpiCard
                                        label="Risk score (rule-based)"
                                        value={`${formatNumber(snapshot.risk_score)} / 100`}
                                        icon={snapshot.risk_category === 'low' ? ShieldAlert : AlertTriangle}
                                        tone={snapshot.risk_category === 'high' ? 'critical' : snapshot.risk_category === 'moderate' ? 'warning' : 'good'}
                                        hint={snapshot.is_incomplete ? `${snapshot.risk_category_label} · incomplete data` : snapshot.risk_category_label}
                                    />
                                </div>
                            ) : null}

                            <Tabs tabs={TABS} active={tab} onChange={setTab} label="Student analytics" />

                            {tab === 'ai' ? (
                                <Card>
                                    <CardHeader
                                        title="Personalised AI recommendations"
                                        description="Generated from an anonymised summary (no name or ID is sent). Suggestions require teacher review."
                                        icon={Sparkles}
                                    />
                                    <div className="px-5 py-4">
                                        <RecommendationPanel
                                            subject="recommendations"
                                            deps={[student.id]}
                                            loadLatest={(signal) => aiService.latestForStudent(student.id, signal)}
                                            generate={() => aiService.generateForStudent(student.id)}
                                            fallback={() => aiService.fallbackForStudent(student.id)}
                                            renderContent={(content) => <RecommendationView content={content} />}
                                        />
                                    </div>
                                </Card>
                            ) : tab === 'risk' && snapshot ? (
                                <RiskBreakdown snapshot={snapshot} methodology={student.risk_methodology} />
                            ) : (
                                <AsyncContent state={performance} loadingLabel="Calculating student analytics…">
                                    {(data) => (
                                        <>
                                            {tab === 'overview' && snapshot ? <Overview summary={student} performance={data} /> : null}
                                            {tab === 'subjects' ? (
                                                <div className="flex flex-col gap-6">
                                                    <SubjectTable subjects={data.subjects} />
                                                    <TopicTable topics={data.topics} />
                                                </div>
                                            ) : null}
                                            {tab === 'history' ? (
                                                <div className="flex flex-col gap-6">
                                                    <SubjectTrendChart series={data.subject_series} subjectNames={data.subject_names} benchmark={data.benchmark} />
                                                    <MetricsTable metrics={data.metrics} thresholds={student.thresholds} />
                                                    <AssessmentHistoryTable history={data.history} />
                                                </div>
                                            ) : null}
                                            {tab === 'gaps' ? (
                                                <div className="flex flex-col gap-6">
                                                    <LearningGapList gaps={data.learning_gaps} benchmark={data.benchmark} caveat={data.caveat} />
                                                    <StudentAnomalies anomalies={data.anomalies} />
                                                </div>
                                            ) : null}
                                        </>
                                    )}
                                </AsyncContent>
                            )}
                        </div>
                    );
                }}
            </AsyncContent>
        </div>
    );
}
