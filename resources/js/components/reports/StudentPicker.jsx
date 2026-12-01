import { useEffect, useId, useState } from 'react';
import { useDebounce } from '../../hooks/useDebounce';
import { isCancellation } from '../../services/api';
import { studentService } from '../../services/studentService';

/**
 * Searchable student selector for the individual student report.
 */
export function StudentPicker({ value, onChange }) {
    const id = useId();
    const [query, setQuery] = useState('');
    const [options, setOptions] = useState([]);
    const debounced = useDebounce(query.trim(), 250);

    useEffect(() => {
        const controller = new AbortController();
        studentService
            .list({ search: debounced, per_page: 20, sort: 'name' }, controller.signal)
            .then((response) => setOptions(response.data))
            .catch((error) => {
                if (!isCancellation(error)) {
                    setOptions([]);
                }
            });

        return () => controller.abort();
    }, [debounced]);

    return (
        <div className="flex flex-col gap-1">
            <label htmlFor={id} className="text-xs font-medium text-slate-600">
                Student
            </label>
            <input
                type="search"
                value={query}
                onChange={(event) => setQuery(event.target.value)}
                placeholder="Filter by name or ID…"
                aria-label="Filter students"
                className="h-8 rounded-lg border-0 bg-slate-50 px-2.5 text-xs ring-1 ring-slate-200 ring-inset focus:ring-2 focus:ring-indigo-500"
            />
            <select
                id={id}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className="h-9 rounded-lg border-0 bg-white px-3 text-sm shadow-sm ring-1 ring-slate-300 ring-inset focus:ring-2 focus:ring-indigo-500"
            >
                <option value="">Select a student…</option>
                {options.map((student) => (
                    <option key={student.id} value={student.id}>
                        {student.name} ({student.student_code})
                    </option>
                ))}
            </select>
        </div>
    );
}
