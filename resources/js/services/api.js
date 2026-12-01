import axios from 'axios';

/**
 * Axios client for the Laravel API. All requests are JSON and relative to /api.
 */
export const api = axios.create({
    baseURL: '/api',
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
});

const DEFAULT_MESSAGES = {
    0: 'The server could not be reached. Check your connection and try again.',
    404: 'The requested record was not found.',
    409: 'This action conflicts with existing data.',
    413: 'The file is too large.',
    419: 'Your session expired. Reload the page and try again.',
    422: 'Some of the submitted information is invalid.',
    429: 'Too many requests. Please wait a moment and try again.',
    500: 'An unexpected server error occurred.',
    503: 'The service is temporarily unavailable.',
};

/**
 * Convert any request failure into one predictable shape.
 *
 * @returns {{status: number, message: string, errors: Record<string, string[]>, code?: string, retryable?: boolean, fallbackAvailable?: boolean, data?: any}}
 */
export function normalizeError(error) {
    if (error?.normalized) {
        return error;
    }

    const response = error?.response;

    if (!response) {
        return { normalized: true, status: 0, message: DEFAULT_MESSAGES[0], errors: {} };
    }

    const data = response.data && typeof response.data === 'object' ? response.data : {};

    return {
        normalized: true,
        status: response.status,
        message: data.message || DEFAULT_MESSAGES[response.status] || `Request failed (HTTP ${response.status}).`,
        errors: data.errors || {},
        code: data.code,
        retryable: data.retryable,
        fallbackAvailable: data.fallback_available,
        data,
    };
}

export function isCancellation(error) {
    return axios.isCancel(error) || error?.name === 'CanceledError' || error?.code === 'ERR_CANCELED';
}

/**
 * Response-error interceptor: every failed request rejects with the normalised error, so callers always
 * receive the server's message (and validation errors) instead of axios's generic "Request failed…".
 * JSON error bodies of blob downloads are parsed first. Cancellations pass through untouched.
 */
export async function rejectWithNormalizedError(error) {
    if (isCancellation(error)) {
        throw error;
    }

    const data = error?.response?.data;

    if (typeof Blob !== 'undefined' && data instanceof Blob) {
        try {
            error.response.data = JSON.parse(await data.text());
        } catch {
            error.response.data = {};
        }
    }

    throw normalizeError(error);
}

api.interceptors.response.use((response) => response, rejectWithNormalizedError);

/**
 * Remove empty filter values so URLs stay clean.
 */
export function cleanParams(params = {}) {
    return Object.fromEntries(
        Object.entries(params).filter(([, value]) => value !== undefined && value !== null && value !== ''),
    );
}

export async function getJson(url, params = {}, signal) {
    const response = await api.get(url, { params: cleanParams(params), signal });

    return response.data;
}

export async function postJson(url, body = {}, config = {}) {
    const response = await api.post(url, body, config);

    return response.data;
}
