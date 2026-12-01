import { Activity, BarChart3, BookOpen, GitCompareArrows, School, TrendingUp } from 'lucide-react';
import { useSearchParams } from 'react-router';
import { AnomaliesTab, ClassesTab, CorrelationsTab, OverviewTab, SubjectsTab, TrendsTab } from '../components/analytics/AnalyticsTabs';
import { FilterBar } from '../components/common/FilterBar';
import { PageHeader } from '../components/common/PageHeader';
import { Tabs } from '../components/common/Tabs';
import { NoDataState } from '../components/imports/NoDataState';
import { useLookups } from '../hooks/useLookups';
import { useUrlFilters } from '../hooks/useUrlFilters';
import { FILTER_KEYS } from '../utils/constants';

const TABS = [
    { id: 'overview', label: 'Descriptive statistics', icon: BarChart3 },
    { id: 'subjects', label: 'Subjects & topics', icon: BookOpen },
    { id: 'classes', label: 'Classes', icon: School },
    { id: 'trends', label: 'Trends', icon: TrendingUp },
    { id: 'anomalies', label: 'Anomalies', icon: Activity },
    { id: 'correlations', label: 'Correlations', icon: GitCompareArrows },
];

const PANELS = { overview: OverviewTab, subjects: SubjectsTab, classes: ClassesTab, trends: TrendsTab, anomalies: AnomaliesTab, correlations: CorrelationsTab };

export default function PerformanceAnalyticsPage() {
    const { lookups } = useLookups();
    const { filters, setFilters, resetFilters, activeCount } = useUrlFilters(FILTER_KEYS);
    const [searchParams, setSearchParams] = useSearchParams();
    const tab = PANELS[searchParams.get('tab')] ? searchParams.get('tab') : 'overview';
    const Panel = PANELS[tab];

    const setTab = (next) =>
        setSearchParams(
            (current) => {
                const params = new URLSearchParams(current);
                params.set('tab', next);

                return params;
            },
            { replace: true },
        );

    return (
        <div className="flex flex-col gap-6">
            <PageHeader
                title="Performance analytics"
                description="Exploratory data analysis: descriptive statistics, subject and class comparisons, chronological trends, explainable anomaly detection and correlations."
            />
            {lookups && !lookups.has_data ? (
                <NoDataState />
            ) : (
                <>
                    <FilterBar filters={filters} setFilters={setFilters} resetFilters={resetFilters} activeCount={activeCount} />
                    <Tabs tabs={TABS} active={tab} onChange={setTab} label="Analytics views" />
                    <Panel filters={filters} />
                </>
            )}
        </div>
    );
}
