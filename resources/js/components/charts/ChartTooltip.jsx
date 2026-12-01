import { formatPercent } from '../../utils/format';

/**
 * Tooltip content: series identity from a coloured mark, values in text colours.
 */
export function ChartTooltip({ active, payload, label, valueFormatter = (value) => formatPercent(value), labelFormatter, footer }) {
    if (!active || !payload?.length) {
        return null;
    }

    return (
        <div className="max-w-xs rounded-lg bg-white px-3 py-2 text-xs shadow-lg ring-1 ring-slate-200">
            <p className="mb-1 font-semibold text-slate-900">{labelFormatter ? labelFormatter(label, payload) : label}</p>
            <ul className="flex flex-col gap-0.5">
                {payload.map((item, index) => (
                    <li key={`${item.dataKey ?? item.name}-${index}`} className="flex items-center gap-2 text-slate-600">
                        <span className="size-2 shrink-0 rounded-full" style={{ backgroundColor: item.color ?? item.payload?.fill }} aria-hidden="true" />
                        <span className="truncate">{item.name}</span>
                        <span className="ml-auto pl-4 font-medium text-slate-900 tabular-nums">{valueFormatter(item.value, item)}</span>
                    </li>
                ))}
            </ul>
            {footer ? <p className="mt-1 border-t border-slate-100 pt-1 text-slate-500">{footer(payload)}</p> : null}
        </div>
    );
}
