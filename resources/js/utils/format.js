const dateFormatter = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
const dateTimeFormatter = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

export function isNumber(value) {
    return typeof value === 'number' && Number.isFinite(value);
}

export function formatPercent(value, digits = 1) {
    return isNumber(value) ? `${value.toFixed(digits)}%` : '—';
}

export function formatNumber(value, digits = 1) {
    return isNumber(value) ? value.toLocaleString('en-IN', { minimumFractionDigits: digits, maximumFractionDigits: digits }) : '—';
}

export function formatInteger(value) {
    return isNumber(value) ? Math.round(value).toLocaleString('en-IN') : '—';
}

export function formatSigned(value, digits = 1, suffix = ' pp') {
    if (!isNumber(value)) {
        return '—';
    }

    return `${value > 0 ? '+' : value < 0 ? '−' : ''}${Math.abs(value).toFixed(digits)}${suffix}`;
}

export function formatDate(value) {
    if (!value) {
        return '—';
    }

    const date = typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) ? new Date(`${value}T00:00:00`) : new Date(value);

    return Number.isNaN(date.getTime()) ? '—' : dateFormatter.format(date);
}

export function formatDateTime(value) {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? '—' : dateTimeFormatter.format(date);
}

export function formatBytes(bytes) {
    if (!isNumber(bytes)) {
        return '—';
    }

    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export function pluralize(count, singular, plural = `${singular}s`) {
    return `${formatInteger(count)} ${count === 1 ? singular : plural}`;
}

export function titleCase(value) {
    return String(value ?? '')
        .replace(/_/g, ' ')
        .replace(/\b\w/g, (letter) => letter.toUpperCase());
}
