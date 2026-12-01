import { useId } from 'react';

const CONTROL = 'h-9 w-full rounded-lg border-0 bg-white px-3 text-sm text-slate-900 shadow-sm ring-1 ring-slate-300 ring-inset focus:ring-2 focus:ring-indigo-500 disabled:bg-slate-50 disabled:text-slate-400';

export function Select({ label, value, onChange, options, placeholder = 'All', className = '', hideLabel = false, disabled = false }) {
    const id = useId();

    return (
        <div className={`flex min-w-0 flex-col gap-1 ${className}`}>
            <label htmlFor={id} className={hideLabel ? 'sr-only' : 'text-xs font-medium text-slate-600'}>
                {label}
            </label>
            <select id={id} value={value} onChange={(event) => onChange(event.target.value)} className={`${CONTROL} pr-8`} disabled={disabled}>
                {placeholder !== null ? <option value="">{placeholder}</option> : null}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </div>
    );
}

export function DateInput({ label, value, onChange, min, max, className = '' }) {
    const id = useId();

    return (
        <div className={`flex min-w-0 flex-col gap-1 ${className}`}>
            <label htmlFor={id} className="text-xs font-medium text-slate-600">
                {label}
            </label>
            <input id={id} type="date" value={value} min={min} max={max} onChange={(event) => onChange(event.target.value)} className={CONTROL} />
        </div>
    );
}

export function TextField({ label, value, onChange, error, hint, type = 'text', suffix, className = '', ...props }) {
    const id = useId();

    return (
        <div className={`flex flex-col gap-1 ${className}`}>
            <label htmlFor={id} className="text-xs font-medium text-slate-700">
                {label}
            </label>
            <div className="relative">
                <input
                    id={id}
                    type={type}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error || hint ? `${id}-help` : undefined}
                    className={`${CONTROL} ${suffix ? 'pr-9' : ''} ${error ? 'ring-rose-400 focus:ring-rose-500' : ''}`}
                    {...props}
                />
                {suffix ? <span className="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs text-slate-400">{suffix}</span> : null}
            </div>
            {error ? (
                <p id={`${id}-help`} className="text-xs text-rose-600">
                    {error}
                </p>
            ) : hint ? (
                <p id={`${id}-help`} className="text-xs text-slate-500">
                    {hint}
                </p>
            ) : null}
        </div>
    );
}

export function Toggle({ checked, onChange, label, description, disabled = false }) {
    const id = useId();

    return (
        <div className="flex items-start justify-between gap-4">
            <div>
                <label htmlFor={id} className="text-sm font-medium text-slate-800">
                    {label}
                </label>
                {description ? <p className="text-xs text-slate-500">{description}</p> : null}
            </div>
            <button
                id={id}
                type="button"
                role="switch"
                aria-checked={checked}
                disabled={disabled}
                onClick={() => onChange(!checked)}
                className={`relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors disabled:opacity-50 ${checked ? 'bg-indigo-600' : 'bg-slate-300'}`}
            >
                <span className={`inline-block size-5 rounded-full bg-white shadow transition-transform ${checked ? 'translate-x-5' : 'translate-x-0.5'}`} />
            </button>
        </div>
    );
}
