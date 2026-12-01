import { CHART } from '../../utils/colors';
import { formatPercent } from '../../utils/format';

/**
 * Bar value label that sits inside the bar end (white) when it fits, otherwise just outside it (text ink).
 * Never clipped by its own mark.
 */
export function BarValueLabel({ x, y, width, height, value, horizontal = false, format = (number) => formatPercent(number) }) {
    if (value === null || value === undefined) {
        return null;
    }

    const text = format(value);
    const needed = text.length * 6.5 + 10;

    if (horizontal) {
        const fits = width >= needed;

        return (
            <text x={fits ? x + width - 6 : x + width + 6} y={y + height / 2} dy="0.35em" textAnchor={fits ? 'end' : 'start'} fontSize={11} fontWeight={600} fill={fits ? '#ffffff' : CHART.secondary}>
                {text}
            </text>
        );
    }

    const fits = height >= 24 && width >= needed - 6;

    return (
        <text x={x + width / 2} y={fits ? y + 14 : y - 6} textAnchor="middle" fontSize={11} fontWeight={600} fill={fits ? '#ffffff' : CHART.secondary}>
            {text}
        </text>
    );
}
