import { Building2, CheckCircle2, History, School, Users } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { AiStatusCard } from '../components/ai/AiStatusCard';
import { InsightsView } from '../components/ai/InsightsView';
import { RecommendationPanel } from '../components/ai/RecommendationPanel';
import { SourceBadge } from '../components/common/Badges';
import { Card, CardHeader } from '../components/common/Card';
import { DataTable } from '../components/common/DataTable';
import { Select } from '../components/common/Fields';
import { InfoCallout } from '../components/common/InfoCallout';
import { PageHeader } from '../components/common/PageHeader';
import { Pagination } from '../components/common/Pagination';
import { AsyncContent } from '../components/common/States';
import { Tabs } from '../components/common/Tabs';
import { NoDataState } from '../components/imports/NoDataState';
import { useApi } from '../hooks/useApi';
import { useLookups } from '../hooks/useLookups';
import { aiService } from '../services/aiService';
import { formatDateTime } from '../utils/format';

function ClassInsights() {
    const { lookups } = useLookups();
    const classes = lookups?.classes ?? [];
    const [classId, setClassId] = useState('');
    const selected = classId || (classes[0] ? String(classes[0].id) : '');

    if (!selected) {
        return null;
    }

    return (
        <Card>
            <CardHeader
                title="Class-level insights"
                description="Aggregated class analytics only; students needing review are sent as anonymous references (L01, L02…)."
                icon={School}
                actions={<Select label="Class" hideLabel value={selected} onChange={setClassId} options={classes.map((item) => ({ value: String(item.id), label: item.name }))} placeholder={null} />}
            />
            <div className="px-5 py-4">
                <RecommendationPanel
                    key={selected}
                    subject="class insights"
                    deps={[selected]}
                    loadLatest={(signal) => aiService.latestForClass(selected, signal)}
                    generate={() => aiService.generateForClass(selected)}
                    fallback={() => aiService.fallbackForClass(selected)}
                    renderContent={(content) => <InsightsView content={content} />}
                />
            </div>
        </Card>
    );
}

function InstitutionSummary() {
    return (
        <Card>
            <CardHeader title="Institution management summary" description="Aggregated across all classes; used by the AI management summary report." icon={Building2} />
            <div className="px-5 py-4">
                <RecommendationPanel
                    subject="management summary"
                    loadLatest={(signal) => aiService.latestForInstitution(signal)}
                    generate={() => aiService.generateForInstitution()}
                    fallback={() => aiService.fallbackForInstitution()}
                    renderContent={(content) => <InsightsView content={content} />}
                />
            </div>
        </Card>
    );
}

function HistoryCard() {
    const [page, setPage] = useState(1);
    const [scope, setScope] = useState('');
    const state = useApi((signal) => aiService.history({ page, scope, per_page: 10 }, signal), [page, scope]);

    return (
        <Card>
            <CardHeader
                title="Generated recommendations and insights"
                icon={History}
                actions={
                    <Select
                        label="Scope"
                        hideLabel
                        value={scope}
                        onChange={(value) => {
                            setScope(value);
                            setPage(1);
                        }}
                        options={[
                            { value: 'student', label: 'Students' },
                            { value: 'class', label: 'Classes' },
                            { value: 'institution', label: 'Institution' },
                        ]}
                        placeholder="All scopes"
                    />
                }
            />
            <AsyncContent state={state}>
                {(response) => (
                    <>
                        <DataTable
                            rows={response.data}
                            empty="Nothing generated yet. Open a student profile or use the panels above."
                            columns={[
                                { key: 'scope_label', header: 'Scope' },
                                {
                                    key: 'target',
                                    header: 'For',
                                    render: (row) =>
                                        row.student ? (
                                            <Link to={`/students/${row.student.id}?tab=ai`} className="font-medium text-indigo-600 hover:text-indigo-500">
                                                {row.student.name}
                                            </Link>
                                        ) : row.class ? (
                                            row.class.name
                                        ) : (
                                            'All classes'
                                        ),
                                },
                                { key: 'source', header: 'Source', render: (row) => <SourceBadge source={row.source} /> },
                                { key: 'model', header: 'Model', render: (row) => row.model ?? '—' },
                                { key: 'notes', header: 'Validation notes', align: 'right', render: (row) => row.validation_notes.length },
                                { key: 'generated_at', header: 'Generated', render: (row) => formatDateTime(row.generated_at) },
                            ]}
                        />
                        <Pagination meta={response.meta} onPageChange={setPage} label="items" />
                    </>
                )}
            </AsyncContent>
        </Card>
    );
}

const TABS = [
    { id: 'classes', label: 'Class insights', icon: School },
    { id: 'institution', label: 'Management summary', icon: Building2 },
    { id: 'students', label: 'Student recommendations', icon: Users },
];

export default function AiRecommendationsPage() {
    const { lookups } = useLookups();
    const [tab, setTab] = useState('classes');

    return (
        <div className="flex flex-col gap-6">
            <PageHeader
                title="AI recommendations"
                description="Generative AI (Google Gemini) turns the computed analytics into suggestions. All numbers come from the database, and every output is validated and labelled before display."
            />
            <AiStatusCard />
            <InfoCallout tone="method" title="How the AI is used">
                <ul className="list-disc pl-4">
                    <li>Statistics, gaps and risk scores are computed by the application, not by the AI.</li>
                    <li>Only anonymised summaries are sent (no names or student IDs). Spreadsheet text is treated as untrusted data.</li>
                    <li>Responses must be valid JSON in a fixed schema. Unknown subjects are removed, figures are checked against the database, and clinical language is rejected.</li>
                    <li>All outputs are suggestions that require teacher review. When Gemini is unavailable, a clearly labelled rule-based fallback can be generated instead.</li>
                </ul>
            </InfoCallout>
            {lookups && !lookups.has_data ? (
                <NoDataState />
            ) : (
                <>
                    <Tabs tabs={TABS} active={tab} onChange={setTab} label="AI scopes" />
                    {tab === 'classes' ? <ClassInsights /> : null}
                    {tab === 'institution' ? <InstitutionSummary /> : null}
                    {tab === 'students' ? (
                        <InfoCallout tone="info" title="Personalised student recommendations">
                            Open any student profile and choose the <strong>AI recommendations</strong> tab, or find a student with the search box at the top of the page.{' '}
                            <Link to="/students?requires_attention=1" className="inline-flex items-center gap-1 font-medium text-indigo-600 hover:text-indigo-500">
                                <CheckCircle2 className="size-4" aria-hidden="true" /> Start with students requiring attention
                            </Link>
                        </InfoCallout>
                    ) : null}
                    <HistoryCard />
                </>
            )}
        </div>
    );
}
