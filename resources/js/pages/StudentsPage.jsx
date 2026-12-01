import { FileDown } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '../components/common/Button';
import { Card } from '../components/common/Card';
import { Select } from '../components/common/Fields';
import { PageHeader } from '../components/common/PageHeader';
import { Pagination } from '../components/common/Pagination';
import { SearchInput } from '../components/common/SearchInput';
import { AsyncContent } from '../components/common/States';
import { useToast } from '../components/common/Toast';
import { NoDataState } from '../components/imports/NoDataState';
import { StudentTable } from '../components/students/StudentTable';
import { useApi } from '../hooks/useApi';
import { useDebounce } from '../hooks/useDebounce';
import { useLookups } from '../hooks/useLookups';
import { useUrlFilters } from '../hooks/useUrlFilters';
import { reportService } from '../services/reportService';
import { studentService } from '../services/studentService';

const KEYS = ['search', 'class_id', 'risk_category', 'status', 'requires_attention', 'sort', 'direction', 'page'];
const DEFAULT_DIRECTION = { name: 'asc', student_code: 'asc' };

export default function StudentsPage() {
    const toast = useToast();
    const { lookups } = useLookups();
    const { filters, setFilters, resetFilters, activeCount } = useUrlFilters(KEYS);
    const [search, setSearch] = useState(filters.search);
    const debouncedSearch = useDebounce(search, 300);
    const [downloading, setDownloading] = useState(false);

    useEffect(() => {
        if (debouncedSearch !== filters.search) {
            setFilters({ search: debouncedSearch });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [debouncedSearch]);

    const sort = { key: filters.sort || 'name', direction: filters.direction || DEFAULT_DIRECTION[filters.sort || 'name'] || 'desc' };
    const state = useApi((signal) => studentService.list({ ...filters, per_page: 15 }, signal), [JSON.stringify(filters)]);

    const onSort = (key) => {
        const direction = sort.key === key ? (sort.direction === 'asc' ? 'desc' : 'asc') : (DEFAULT_DIRECTION[key] ?? 'desc');
        setFilters({ sort: key, direction });
    };

    const downloadAttention = async () => {
        setDownloading(true);

        try {
            await reportService.download('/reports/attention', { class_id: filters.class_id, risk_category: filters.risk_category }, 'csv');
            toast.success('The students-requiring-attention list was downloaded.');
        } catch (error) {
            toast.error(error.message);
        } finally {
            setDownloading(false);
        }
    };

    if (lookups && !lookups.has_data) {
        return (
            <div className="flex flex-col gap-6">
                <PageHeader title="Students" description="Search and filter students, then open a profile for detailed analytics." />
                <NoDataState />
            </div>
        );
    }

    return (
        <div className="flex flex-col gap-6">
            <PageHeader
                title="Students"
                description="Search by name or ID, filter by class, risk or status, and sort by performance. Open a profile for detailed analytics and AI recommendations."
                actions={
                    <Button variant="secondary" icon={FileDown} onClick={downloadAttention} loading={downloading}>
                        Attention list (CSV)
                    </Button>
                }
            />

            <Card>
                <div className="grid grid-cols-1 items-end gap-3 border-b border-slate-100 p-4 md:grid-cols-2 xl:grid-cols-6">
                    <div className="flex flex-col gap-1 xl:col-span-2">
                        <span className="text-xs font-medium text-slate-600">Search</span>
                        <SearchInput value={search} onChange={setSearch} placeholder="Name or student ID…" label="Search students by name or ID" />
                    </div>
                    <Select label="Class" value={filters.class_id} onChange={(value) => setFilters({ class_id: value })} options={(lookups?.classes ?? []).map((item) => ({ value: String(item.id), label: item.name }))} placeholder="All classes" />
                    <Select label="Risk category" value={filters.risk_category} onChange={(value) => setFilters({ risk_category: value })} options={lookups?.risk_categories ?? []} placeholder="All risk levels" />
                    <Select label="Academic status" value={filters.status} onChange={(value) => setFilters({ status: value })} options={lookups?.academic_statuses ?? []} placeholder="All statuses" />
                    <Select
                        label="Attention"
                        value={filters.requires_attention}
                        onChange={(value) => setFilters({ requires_attention: value })}
                        options={[
                            { value: '1', label: 'Requires attention' },
                            { value: '0', label: 'No attention flag' },
                        ]}
                        placeholder="All students"
                    />
                </div>
                {activeCount > 0 ? (
                    <div className="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-2 text-xs text-slate-500">
                        <span>{state.data ? `${state.data.meta.total} student(s) match` : 'Filtering…'}</span>
                        <button
                            type="button"
                            className="font-medium text-indigo-600 hover:text-indigo-500"
                            onClick={() => {
                                setSearch('');
                                resetFilters();
                            }}
                        >
                            Clear all
                        </button>
                    </div>
                ) : null}
                <AsyncContent state={state} loadingLabel="Loading students…" errorTitle="Students could not be loaded">
                    {(response) => (
                        <>
                            <StudentTable students={response.data} sort={sort} onSort={onSort} />
                            <Pagination meta={response.meta} onPageChange={(page) => setFilters({ page })} label="students" />
                        </>
                    )}
                </AsyncContent>
            </Card>
        </div>
    );
}
