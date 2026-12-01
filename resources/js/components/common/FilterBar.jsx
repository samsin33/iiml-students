import { RotateCcw } from 'lucide-react';
import { useLookups } from '../../hooks/useLookups';
import { Button } from './Button';
import { DateInput, Select } from './Fields';

/**
 * One filter row above everything it scopes. Every chart on the page re-renders against the same slice.
 */
export function FilterBar({ filters, setFilters, resetFilters, activeCount, show = ['class_id', 'subject_id', 'assessment_id', 'date_from', 'date_to', 'risk_category'], extra }) {
    const { lookups } = useLookups();

    const options = {
        class_id: (lookups?.classes ?? []).map((item) => ({ value: String(item.id), label: item.name })),
        subject_id: (lookups?.subjects ?? []).map((item) => ({ value: String(item.id), label: item.name })),
        assessment_id: (lookups?.assessments ?? []).map((item) => ({ value: String(item.id), label: item.label })),
        risk_category: (lookups?.risk_categories ?? []).map((item) => ({ value: item.value, label: item.label })),
    };

    return (
        <div className="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200/80">
            <div className="grid grid-cols-2 items-end gap-3 md:grid-cols-3 xl:grid-cols-7">
                {show.includes('class_id') ? <Select label="Class" value={filters.class_id} onChange={(value) => setFilters({ class_id: value })} options={options.class_id} placeholder="All classes" /> : null}
                {show.includes('subject_id') ? <Select label="Subject" value={filters.subject_id} onChange={(value) => setFilters({ subject_id: value })} options={options.subject_id} placeholder="All subjects" /> : null}
                {show.includes('assessment_id') ? <Select label="Assessment" value={filters.assessment_id} onChange={(value) => setFilters({ assessment_id: value })} options={options.assessment_id} placeholder="All assessments" /> : null}
                {show.includes('date_from') ? (
                    <DateInput label="From" value={filters.date_from} max={filters.date_to || lookups?.date_range?.max || undefined} onChange={(value) => setFilters({ date_from: value })} />
                ) : null}
                {show.includes('date_to') ? <DateInput label="To" value={filters.date_to} min={filters.date_from || undefined} onChange={(value) => setFilters({ date_to: value })} /> : null}
                {show.includes('risk_category') ? <Select label="Risk category" value={filters.risk_category} onChange={(value) => setFilters({ risk_category: value })} options={options.risk_category} placeholder="All risk levels" /> : null}
                {extra}
                <Button variant="ghost" icon={RotateCcw} onClick={resetFilters} disabled={activeCount === 0} className="justify-self-start">
                    Reset{activeCount ? ` (${activeCount})` : ''}
                </Button>
            </div>
        </div>
    );
}
