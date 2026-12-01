import { Calculator } from 'lucide-react';
import { SERIES } from '../../utils/colors';
import { formatNumber, formatPercent } from '../../utils/format';
import { RiskBadge } from '../common/Badges';
import { Card, CardHeader } from '../common/Card';
import { DataTable } from '../common/DataTable';
import { InfoCallout } from '../common/InfoCallout';

const COMPONENT_COLORS = { academic: SERIES[0], attendance: SERIES[1], assignment: SERIES[2] };

/**
 * Explains exactly how the rule-based risk score was built from its factors.
 */
export function RiskBreakdown({ snapshot, methodology }) {
    const included = snapshot.factors.filter((factor) => factor.status === 'included' && factor.contribution > 0);

    return (
        <div className="flex flex-col gap-6">
            <InfoCallout tone="method" title="Rule-based academic risk score — not a predictive machine-learning model">
                {methodology.overall}
            </InfoCallout>

            <Card>
                <CardHeader
                    title="Risk score composition"
                    icon={Calculator}
                    actions={
                        <div className="flex items-center gap-2">
                            <span className="text-2xl font-semibold text-slate-900">{formatNumber(snapshot.risk_score)}</span>
                            <span className="text-sm text-slate-500">/ 100</span>
                            <RiskBadge category={snapshot.risk_category} incomplete={snapshot.is_incomplete} />
                        </div>
                    }
                />
                <div className="flex flex-col gap-4 px-5 py-4">
                    <div>
                        <div className="relative h-4 w-full overflow-hidden rounded bg-slate-100" role="img" aria-label={`Risk score ${snapshot.risk_score} out of 100`}>
                            <div className="flex h-full gap-0.5" style={{ width: `${Math.min(100, snapshot.risk_score)}%` }}>
                                {included.map((factor) => (
                                    <div
                                        key={factor.key}
                                        className="h-full first:rounded-l last:rounded-r"
                                        title={`${factor.label}: ${factor.contribution} points`}
                                        style={{ width: `${(factor.contribution / snapshot.risk_score) * 100}%`, backgroundColor: COMPONENT_COLORS[factor.key] }}
                                    />
                                ))}
                            </div>
                        </div>
                        <ul className="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                            {snapshot.factors.map((factor) => (
                                <li key={factor.key} className="flex items-center gap-1.5 text-xs text-slate-600">
                                    <span className="size-2.5 rounded-sm" style={{ backgroundColor: COMPONENT_COLORS[factor.key] }} aria-hidden="true" />
                                    {factor.label}: {factor.contribution === null ? factor.status : `${formatNumber(factor.contribution, 2)} pts`}
                                </li>
                            ))}
                        </ul>
                    </div>
                    <div className="grid gap-3 text-xs text-slate-500 sm:grid-cols-3">
                        {methodology.categories.map((category) => (
                            <div key={category.category} className="rounded-lg bg-slate-50 px-3 py-2">
                                <span className="font-medium text-slate-700">{category.label}</span>: {category.from}–{category.to}
                            </div>
                        ))}
                    </div>
                </div>
                <DataTable
                    rowKey="key"
                    rows={snapshot.factors}
                    columns={[
                        { key: 'label', header: 'Factor', className: 'font-medium text-slate-900' },
                        { key: 'value', header: 'Value', align: 'right', render: (row) => formatPercent(row.value) },
                        { key: 'threshold', header: 'Threshold', align: 'right', render: (row) => formatPercent(row.threshold, 0) },
                        { key: 'component_risk', header: 'Component risk', align: 'right', render: (row) => formatNumber(row.component_risk, 2) },
                        { key: 'effective_weight', header: 'Effective weight', align: 'right', render: (row) => (row.effective_weight === null ? row.status : formatPercent(row.effective_weight)) },
                        { key: 'contribution', header: 'Points', align: 'right', render: (row) => formatNumber(row.contribution, 2) },
                    ]}
                />
                <ul className="flex flex-col gap-2 border-t border-slate-100 px-5 py-4 text-sm text-slate-600">
                    {snapshot.factors.map((factor) => (
                        <li key={factor.key} className="flex gap-2">
                            <span className="mt-1.5 size-2 shrink-0 rounded-full" style={{ backgroundColor: COMPONENT_COLORS[factor.key] }} aria-hidden="true" />
                            {factor.explanation}
                        </li>
                    ))}
                </ul>
            </Card>

            <Card>
                <CardHeader title="Formulas and weights" description="Configurable on the Settings page." />
                <DataTable
                    rowKey="key"
                    rows={methodology.components}
                    columns={[
                        { key: 'label', header: 'Component' },
                        { key: 'enabled', header: 'Enabled', render: (row) => (row.enabled ? 'Yes' : 'No') },
                        { key: 'weight', header: 'Weight', align: 'right', render: (row) => formatPercent(row.weight, 0) },
                        { key: 'formula', header: 'Formula', render: (row) => <code className="text-xs">{row.formula}</code> },
                    ]}
                />
            </Card>
        </div>
    );
}
