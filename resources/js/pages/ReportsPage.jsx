import { FilterBar } from '../components/common/FilterBar';
import { InfoCallout } from '../components/common/InfoCallout';
import { PageHeader } from '../components/common/PageHeader';
import { NoDataState } from '../components/imports/NoDataState';
import { ReportCard } from '../components/reports/ReportCard';
import { useLookups } from '../hooks/useLookups';
import { useUrlFilters } from '../hooks/useUrlFilters';
import { REPORTS } from '../services/reportService';
import { FILTER_KEYS } from '../utils/constants';

export default function ReportsPage() {
    const { lookups } = useLookups();
    const { filters, setFilters, resetFilters, activeCount } = useUrlFilters(FILTER_KEYS);

    return (
        <div className="flex flex-col gap-6">
            <PageHeader
                title="Reports"
                description="Download professional PDF reports or tidy CSV exports. Every report states the applied filters, methodology and limitations; CSV cells are protected against spreadsheet formula injection."
            />
            {lookups && !lookups.has_data ? (
                <NoDataState />
            ) : (
                <>
                    <FilterBar filters={filters} setFilters={setFilters} resetFilters={resetFilters} activeCount={activeCount} />
                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-4">
                        {REPORTS.map((report) => (
                            <ReportCard key={report.type} report={report} filters={filters} />
                        ))}
                    </div>
                    <InfoCallout tone="method" title="What every report contains">
                        Institution and project name, report title, generation time, applied filters, KPIs, tables, bar charts (PDF), key findings computed from the data, recommendations with a clear source label
                        (rule-based, Gemini or fallback), methodology notes and limitations. Reports never include predictions of future performance.
                    </InfoCallout>
                </>
            )}
        </div>
    );
}
