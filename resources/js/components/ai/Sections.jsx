import { formatPercent } from '../../utils/format';
import { Badge, SeverityBadge } from '../common/Badges';

export function Section({ title, children, count }) {
    return (
        <section className="flex flex-col gap-2">
            <h3 className="flex items-center gap-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                {title}
                {count !== undefined ? <span className="rounded-full bg-slate-100 px-1.5 text-[11px] font-medium text-slate-600 normal-case">{count}</span> : null}
            </h3>
            {children}
        </section>
    );
}

export function EmptyLine({ children = 'None identified.' }) {
    return <p className="text-sm text-slate-500">{children}</p>;
}

const PRIORITY = { High: 'red', Medium: 'amber', Low: 'green' };

export function RecommendationList({ items }) {
    if (!items?.length) {
        return <EmptyLine>No recommendations.</EmptyLine>;
    }

    return (
        <ol className="flex flex-col gap-3">
            {items.map((item, index) => (
                <li key={index} className="rounded-lg bg-white p-3 ring-1 ring-slate-200">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge tone={PRIORITY[item.priority] ?? 'gray'} dot>
                            {item.priority} priority
                        </Badge>
                        {item.subject ? <Badge tone="gray">{item.topic ? `${item.subject} · ${item.topic}` : item.subject}</Badge> : null}
                        {item.duration ? <span className="text-xs text-slate-500">Suggested duration: {item.duration}</span> : null}
                    </div>
                    <p className="mt-2 text-sm font-medium text-slate-900">{item.action}</p>
                    <p className="mt-1 text-xs leading-5 text-slate-500">
                        <span className="font-semibold text-slate-600">Evidence: </span>
                        {item.reason}
                    </p>
                </li>
            ))}
        </ol>
    );
}

export function GapList({ items }) {
    if (!items?.length) {
        return <EmptyLine>No learning gaps below the benchmark.</EmptyLine>;
    }

    return (
        <ul className="flex flex-col divide-y divide-slate-100 rounded-lg ring-1 ring-slate-200">
            {items.map((item, index) => (
                <li key={index} className="flex flex-col gap-1 p-3 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                    <div className="min-w-0">
                        <p className="text-sm font-medium text-slate-900">{item.topic ? `${item.subject} · ${item.topic}` : item.subject}</p>
                        <p className="text-xs leading-5 text-slate-500">{item.evidence}</p>
                    </div>
                    <div className="flex shrink-0 items-center gap-2">
                        <span className="text-sm font-semibold text-slate-900 tabular-nums">{formatPercent(item.observed_performance)}</span>
                        <SeverityBadge severity={item.severity} />
                    </div>
                </li>
            ))}
        </ul>
    );
}

export function StrengthList({ items }) {
    if (!items?.length) {
        return <EmptyLine>No subject is at or above the benchmark yet.</EmptyLine>;
    }

    return (
        <ul className="flex flex-col gap-2">
            {items.map((item, index) => (
                <li key={index} className="rounded-lg bg-emerald-50/60 p-3 ring-1 ring-emerald-100">
                    <p className="text-sm font-medium text-emerald-900">{item.subject}</p>
                    <p className="text-xs leading-5 text-emerald-800">{item.evidence}</p>
                </li>
            ))}
        </ul>
    );
}

export function Paragraphs({ text }) {
    return (
        <div className="flex flex-col gap-2 text-sm leading-6 text-slate-700">
            {String(text ?? '')
                .split(/\n{2,}/)
                .map((paragraph, index) => (
                    <p key={index} className="whitespace-pre-line">
                        {paragraph}
                    </p>
                ))}
        </div>
    );
}
