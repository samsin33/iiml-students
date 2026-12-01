import { AlertTriangle, Info, Lightbulb, ShieldCheck } from 'lucide-react';

const TONES = {
    info: ['bg-sky-50 text-sky-900 ring-sky-200', Info, 'text-sky-600'],
    warning: ['bg-amber-50 text-amber-900 ring-amber-200', AlertTriangle, 'text-amber-600'],
    method: ['bg-slate-50 text-slate-700 ring-slate-200', Lightbulb, 'text-indigo-500'],
    safe: ['bg-emerald-50 text-emerald-900 ring-emerald-200', ShieldCheck, 'text-emerald-600'],
};

export function InfoCallout({ tone = 'info', title, children, className = '' }) {
    const [classes, Icon, iconColor] = TONES[tone];

    return (
        <div className={`flex gap-3 rounded-xl p-4 text-sm ring-1 ring-inset ${classes} ${className}`}>
            <Icon className={`mt-0.5 size-4 shrink-0 ${iconColor}`} aria-hidden="true" />
            <div className="min-w-0 leading-6">
                {title ? <p className="font-semibold">{title}</p> : null}
                <div className={title ? 'mt-0.5' : ''}>{children}</div>
            </div>
        </div>
    );
}
