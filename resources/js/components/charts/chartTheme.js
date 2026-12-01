import { CHART } from '../../utils/colors';

/** Recessive chrome: muted tick text, hairline solid axis and grid. */
export const axisProps = {
    tick: { fill: CHART.muted, fontSize: 12 },
    axisLine: { stroke: CHART.axis },
    tickLine: false,
};

export const gridProps = { stroke: CHART.grid, strokeWidth: 1 };

export const benchmarkLineProps = { stroke: CHART.benchmark, strokeDasharray: '4 4', strokeWidth: 1.5, ifOverflow: 'extendDomain' };

/**
 * A rounded, padded percentage domain that always includes the given reference values.
 */
export function percentDomain(values, references = []) {
    const all = [...values, ...references].filter((value) => typeof value === 'number' && Number.isFinite(value));

    if (all.length === 0) {
        return [0, 100];
    }

    const low = Math.max(0, Math.floor((Math.min(...all) - 5) / 10) * 10);
    const high = Math.min(100, Math.ceil((Math.max(...all) + 5) / 10) * 10);

    return [low, Math.max(high, low + 10)];
}

/**
 * Evenly spaced, round ticks for a percentage domain (every 10 points, or every 5 for narrow ranges).
 */
export function percentTicks([low, high]) {
    const step = high - low <= 30 ? 5 : 10;
    const ticks = [];

    for (let value = low; value <= high + 1e-9; value += step) {
        ticks.push(value);
    }

    return ticks;
}
