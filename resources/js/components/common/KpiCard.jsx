import { InfoTip } from './Tooltip';

const TONES = {
    default: 'bg-indigo-50 text-indigo-600',
    good: 'bg-emerald-50 text-emerald-600',
    warning: 'bg-amber-50 text-amber-600',
    critical: 'bg-rose-50 text-rose-600',
    neutral: 'bg-slate-100 text-slate-600',
};

/**
 * Stat tile: sentence-case label, proportional-figure value, optional context line.
 */
export function KpiCard({ label, value, hint, icon: Icon, tone = 'default', info }) {
    return (
        <div className="flex items-start gap-3 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200/80">
            {Icon ? (
                <span className={`flex size-9 shrink-0 items-center justify-center rounded-lg ${TONES[tone]}`}>
                    <Icon className="size-[18px]" aria-hidden="true" />
                </span>
            ) : null}
            <div className="min-w-0">
                <p className="flex items-center gap-1 text-xs font-medium text-slate-500">
                    {label}
                    {info ? <InfoTip text={info} /> : null}
                </p>
                <p className="mt-1 text-2xl font-semibold tracking-tight text-slate-900">{value}</p>
                {hint ? <p className="mt-0.5 truncate text-xs text-slate-500">{hint}</p> : null}
            </div>
        </div>
    );
}
