import { ArrowDownRight, ArrowUpRight, TrendingDown, TrendingUp } from 'lucide-react';
import { formatPercent, formatSigned } from '../../utils/format';
import { Card, CardHeader } from '../common/Card';

function RankList({ title, icon: Icon, items, tone }) {
    return (
        <div className="flex flex-col gap-3">
            <p className={`flex items-center gap-1.5 text-xs font-semibold tracking-wide uppercase ${tone === 'good' ? 'text-emerald-700' : 'text-rose-700'}`}>
                <Icon className="size-4" aria-hidden="true" />
                {title}
            </p>
            {items.length === 0 ? (
                <p className="text-sm text-slate-500">Not enough subjects to rank.</p>
            ) : (
                <ol className="flex flex-col gap-3">
                    {items.map((item, index) => (
                        <li key={item.subject_id} className="flex flex-col gap-1.5">
                            <div className="flex items-baseline justify-between gap-2 text-sm">
                                <span className="truncate font-medium text-slate-800">
                                    <span className="mr-1.5 text-slate-400">{index + 1}.</span>
                                    {item.subject}
                                </span>
                                <span className="shrink-0 font-semibold text-slate-900">{formatPercent(item.average)}</span>
                            </div>
                            <div className="h-1.5 rounded-full bg-slate-100">
                                <div className="h-1.5 rounded-full bg-[#2a78d6]" style={{ width: `${Math.max(0, Math.min(100, item.average))}%` }} />
                            </div>
                            <p className={`flex items-center gap-1 text-xs ${item.difference_from_benchmark >= 0 ? 'text-emerald-700' : 'text-rose-700'}`}>
                                {item.difference_from_benchmark >= 0 ? <ArrowUpRight className="size-3" aria-hidden="true" /> : <ArrowDownRight className="size-3" aria-hidden="true" />}
                                {formatSigned(item.difference_from_benchmark)} vs. benchmark
                            </p>
                        </li>
                    ))}
                </ol>
            )}
        </div>
    );
}

export function SubjectRanking({ ranking }) {
    return (
        <Card>
            <CardHeader title="Top-performing and struggling subjects" description="Ranked by average score percentage." />
            <div className="grid gap-6 px-5 py-4 sm:grid-cols-2">
                <RankList title="Top performing" icon={TrendingUp} items={ranking?.top ?? []} tone="good" />
                <RankList title="Struggling" icon={TrendingDown} items={ranking?.struggling ?? []} tone="bad" />
            </div>
        </Card>
    );
}
