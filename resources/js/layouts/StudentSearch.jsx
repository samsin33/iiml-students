import { Search } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { useNavigate } from 'react-router';
import { useDebounce } from '../hooks/useDebounce';
import { isCancellation } from '../services/api';
import { studentService } from '../services/studentService';
import { RiskBadge } from '../components/common/Badges';

/**
 * Global student search (name or ID) with keyboard-navigable suggestions.
 */
export function StudentSearch() {
    const navigate = useNavigate();
    const listId = useId();
    const [query, setQuery] = useState('');
    const [results, setResults] = useState([]);
    const [open, setOpen] = useState(false);
    const [highlight, setHighlight] = useState(0);
    const debounced = useDebounce(query.trim(), 250);
    const containerRef = useRef(null);

    useEffect(() => {
        if (debounced.length < 2) {
            setResults([]);

            return undefined;
        }

        const controller = new AbortController();
        studentService
            .list({ search: debounced, per_page: 6, sort: 'name' }, controller.signal)
            .then((response) => {
                setResults(response.data);
                setHighlight(0);
                setOpen(true);
            })
            .catch((error) => {
                if (!isCancellation(error)) {
                    setResults([]);
                }
            });

        return () => controller.abort();
    }, [debounced]);

    useEffect(() => {
        const onClick = (event) => {
            if (!containerRef.current?.contains(event.target)) {
                setOpen(false);
            }
        };
        document.addEventListener('mousedown', onClick);

        return () => document.removeEventListener('mousedown', onClick);
    }, []);

    const choose = (student) => {
        setOpen(false);
        setQuery('');
        navigate(`/students/${student.id}`);
    };

    const onKeyDown = (event) => {
        if (!open || results.length === 0) {
            return;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setHighlight((index) => (index + 1) % results.length);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setHighlight((index) => (index - 1 + results.length) % results.length);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            choose(results[highlight]);
        } else if (event.key === 'Escape') {
            setOpen(false);
        }
    };

    return (
        <div ref={containerRef} className="relative w-full max-w-md">
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
            <input
                type="search"
                role="combobox"
                aria-expanded={open}
                aria-controls={listId}
                aria-autocomplete="list"
                aria-label="Search students by name or ID"
                placeholder="Search students by name or ID…"
                value={query}
                onChange={(event) => setQuery(event.target.value)}
                onFocus={() => results.length > 0 && setOpen(true)}
                onKeyDown={onKeyDown}
                className="h-9 w-full rounded-lg border-0 bg-slate-100 pr-3 pl-9 text-sm text-slate-900 placeholder:text-slate-500 focus:bg-white focus:ring-2 focus:ring-indigo-500 [&::-webkit-search-cancel-button]:hidden"
            />
            {open ? (
                <ul id={listId} role="listbox" className="absolute top-full right-0 left-0 z-40 mt-1 max-h-80 overflow-auto rounded-xl bg-white py-1 shadow-lg ring-1 ring-slate-200">
                    {results.length === 0 ? (
                        <li className="px-3 py-2 text-sm text-slate-500">No students match “{debounced}”.</li>
                    ) : (
                        results.map((student, index) => (
                            <li
                                key={student.id}
                                role="option"
                                aria-selected={index === highlight}
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() => choose(student)}
                                onMouseEnter={() => setHighlight(index)}
                                className={`flex cursor-pointer items-center justify-between gap-3 px-3 py-2 text-sm ${index === highlight ? 'bg-indigo-50' : ''}`}
                            >
                                <span className="min-w-0">
                                    <span className="block truncate font-medium text-slate-900">{student.name}</span>
                                    <span className="block text-xs text-slate-500">
                                        {student.student_code} · {student.class.name}
                                    </span>
                                </span>
                                <RiskBadge category={student.risk_category} />
                            </li>
                        ))
                    )}
                </ul>
            ) : null}
        </div>
    );
}
