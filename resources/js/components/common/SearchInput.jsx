import { Search, X } from 'lucide-react';

export function SearchInput({ value, onChange, placeholder = 'Search…', label = 'Search', className = '' }) {
    return (
        <div className={`relative ${className}`}>
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
            <input
                type="search"
                value={value}
                onChange={(event) => onChange(event.target.value)}
                placeholder={placeholder}
                aria-label={label}
                className="h-9 w-full rounded-lg border-0 bg-white pr-8 pl-9 text-sm text-slate-900 shadow-sm ring-1 ring-slate-300 ring-inset placeholder:text-slate-400 focus:ring-2 focus:ring-indigo-500 [&::-webkit-search-cancel-button]:hidden"
            />
            {value ? (
                <button type="button" onClick={() => onChange('')} className="absolute top-1/2 right-2 -translate-y-1/2 rounded p-0.5 text-slate-400 hover:text-slate-600" aria-label="Clear search">
                    <X className="size-4" aria-hidden="true" />
                </button>
            ) : null}
        </div>
    );
}
