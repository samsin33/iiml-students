import { AlertTriangle, ArrowDownRight, ArrowRight, ArrowUpRight, Bot, CircleHelp, Shuffle, Sparkles } from 'lucide-react';

const TONES = {
    gray: 'bg-slate-100 text-slate-700 ring-slate-500/15',
    green: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    amber: 'bg-amber-50 text-amber-800 ring-amber-600/25',
    orange: 'bg-orange-50 text-orange-800 ring-orange-600/25',
    red: 'bg-rose-50 text-rose-700 ring-rose-600/20',
    blue: 'bg-sky-50 text-sky-700 ring-sky-600/20',
    indigo: 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
    violet: 'bg-violet-50 text-violet-700 ring-violet-600/20',
};

const DOTS = {
    gray: 'bg-slate-400',
    green: 'bg-emerald-500',
    amber: 'bg-amber-500',
    orange: 'bg-orange-500',
    red: 'bg-rose-500',
    blue: 'bg-sky-500',
    indigo: 'bg-indigo-500',
    violet: 'bg-violet-500',
};

export function Badge({ tone = 'gray', dot = false, icon: Icon, children, title }) {
    return (
        <span title={title} className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset ${TONES[tone]}`}>
            {dot ? <span className={`size-1.5 rounded-full ${DOTS[tone]}`} aria-hidden="true" /> : null}
            {Icon ? <Icon className="size-3" aria-hidden="true" /> : null}
            {children}
        </span>
    );
}

const RISK = { low: ['green', 'Low risk'], moderate: ['amber', 'Moderate risk'], high: ['red', 'High risk'] };

export function RiskBadge({ category, incomplete = false }) {
    if (!category) {
        return <Badge>Not scored</Badge>;
    }

    const [tone, label] = RISK[category] ?? ['gray', category];

    return (
        <Badge tone={tone} dot title={incomplete ? 'Some metrics were unavailable; weights were re-normalised.' : undefined}>
            {label}
            {incomplete ? '*' : ''}
        </Badge>
    );
}

const SEVERITY = { low: ['amber', 'Low'], moderate: ['orange', 'Moderate'], high: ['red', 'High'] };

export function SeverityBadge({ severity }) {
    if (!severity) {
        return <Badge tone="green">Meets benchmark</Badge>;
    }

    const [tone, label] = SEVERITY[String(severity).toLowerCase()] ?? ['gray', severity];

    return (
        <Badge tone={tone} dot>
            {label}
        </Badge>
    );
}

const STATUS = {
    excelling: 'green',
    on_track: 'blue',
    approaching_benchmark: 'amber',
    below_benchmark: 'orange',
    well_below_benchmark: 'red',
};

export function StatusBadge({ status, label }) {
    return <Badge tone={STATUS[status] ?? 'gray'}>{label ?? status}</Badge>;
}

const TREND = {
    improving: ['green', ArrowUpRight, 'Improving'],
    declining: ['red', ArrowDownRight, 'Declining'],
    consistent: ['gray', ArrowRight, 'Consistent'],
    fluctuating: ['violet', Shuffle, 'Fluctuating'],
    insufficient_data: ['gray', CircleHelp, 'Insufficient data'],
};

export function TrendBadge({ trend }) {
    const [tone, icon, label] = TREND[trend] ?? ['gray', CircleHelp, trend ?? '—'];

    return (
        <Badge tone={tone} icon={icon}>
            {label}
        </Badge>
    );
}

export function SourceBadge({ source }) {
    return source === 'gemini' ? (
        <Badge tone="indigo" icon={Sparkles}>
            Gemini AI
        </Badge>
    ) : (
        <Badge tone="amber" icon={Bot}>
            Rule-based fallback
        </Badge>
    );
}

const IMPORT_STATUS = {
    completed: ['green', 'Completed'],
    completed_with_errors: ['amber', 'Completed with issues'],
    failed: ['red', 'Failed'],
    processing: ['blue', 'Processing'],
};

export function ImportStatusBadge({ status }) {
    const [tone, label] = IMPORT_STATUS[status] ?? ['gray', status];

    return (
        <Badge tone={tone} dot>
            {label}
        </Badge>
    );
}

export function AttentionBadge() {
    return (
        <Badge tone="red" icon={AlertTriangle}>
            Needs attention
        </Badge>
    );
}
