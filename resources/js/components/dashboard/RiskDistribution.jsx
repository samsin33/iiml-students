import { ShieldAlert, ShieldCheck, ShieldHalf } from 'lucide-react';
import { RISK_COLORS } from '../../utils/colors';
import { ChartCard } from '../common/ChartCard';

const ICONS = { low: ShieldCheck, moderate: ShieldHalf, high: ShieldAlert };

/**
 * Part-to-whole as a tall segmented bar (status colours, always paired with icon + label).
 */
export function RiskDistribution({ categories, title = 'Student risk distribution', description = 'Rule-based academic risk categories (not a predictive model).', footer }) {
    const total = categories.reduce((sum, item) => sum + item.count, 0);

    return (
        <ChartCard
            title={title}
            description={description}
            empty={total === 0}
            height="auto"
            footer={footer}
            table={{
                columns: [
                    { key: 'label', header: 'Category' },
                    { key: 'count', header: 'Students', align: 'right' },
                    { key: 'share', header: 'Share', align: 'right', render: (row) => `${total ? Math.round((row.count / total) * 100) : 0}%` },
                ],
                rows: categories,
            }}
        >
            <div className="flex flex-col gap-5 py-2">
                <div className="flex h-7 w-full gap-0.5 overflow-hidden rounded" role="img" aria-label={categories.map((item) => `${item.label}: ${item.count}`).join(', ')}>
                    {categories
                        .filter((item) => item.count > 0)
                        .map((item) => {
                            const share = Math.round((item.count / total) * 100);

                            return (
                                <div
                                    key={item.category}
                                    title={`${item.label}: ${item.count} student(s), ${share}%`}
                                    className="flex h-full items-center rounded px-2 text-xs font-semibold"
                                    style={{ width: `${(item.count / total) * 100}%`, backgroundColor: RISK_COLORS[item.category], color: item.category === 'moderate' ? '#0b0b0b' : '#ffffff' }}
                                >
                                    {share >= 9 ? `${share}%` : ''}
                                </div>
                            );
                        })}
                </div>
                <ul className="grid grid-cols-3 gap-3">
                    {categories.map((item) => {
                        const Icon = ICONS[item.category];

                        return (
                            <li key={item.category} className="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2">
                                <Icon className="size-4 shrink-0" style={{ color: RISK_COLORS[item.category] }} aria-hidden="true" />
                                <div className="min-w-0">
                                    <p className="truncate text-xs text-slate-500">{item.label}</p>
                                    <p className="text-lg font-semibold text-slate-900">{item.count}</p>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            </div>
        </ChartCard>
    );
}
