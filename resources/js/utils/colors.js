/**
 * Chart colours. Categorical slots follow a fixed, validated order (never cycled, never assigned by rank):
 * the first three pass every colour-vision check for all pairs; up to five pass for adjacent pairs.
 * Status colours are reserved for meaning (risk, severity) and always appear with a text label.
 */
export const SERIES = ['#2a78d6', '#eb6834', '#1baf7a', '#eda100', '#e87ba4', '#008300', '#6250d6', '#e34948'];

export const OTHER = '#898781';

export const STATUS = {
    good: '#0ca30c',
    warning: '#fab219',
    serious: '#ec835a',
    critical: '#d03b3b',
};

export const RISK_COLORS = { low: STATUS.good, moderate: STATUS.warning, high: STATUS.critical };

export const SEVERITY_COLORS = { low: STATUS.warning, moderate: STATUS.serious, high: STATUS.critical };

export const CHART = {
    grid: '#e1e0d9',
    axis: '#c3c2b7',
    muted: '#898781',
    secondary: '#52514e',
    primary: '#0b0b0b',
    surface: '#ffffff',
    benchmark: '#52514e',
    classMarker: '#0f766e',
};

/**
 * Colour for an entity by its position in the full (unfiltered) list, so colours follow the entity.
 */
export function colorForEntity(name, allNames = []) {
    const index = allNames.indexOf(name);

    return index >= 0 && index < SERIES.length ? SERIES[index] : OTHER;
}
