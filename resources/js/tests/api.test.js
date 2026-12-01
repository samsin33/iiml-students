import { describe, expect, it } from 'vitest';
import { normalizeError, rejectWithNormalizedError } from '../services/api';

function axiosError(status, data) {
    return { isAxiosError: true, message: `Request failed with status code ${status}`, response: { status, data } };
}

describe('API error normalisation', () => {
    it('rejects with the server message instead of the generic axios text', async () => {
        const error = axiosError(502, {
            message: 'Gemini returned a response that failed validation, so it was not saved or displayed: the summary cited figure(s) not present in the source data (25%).',
            code: 'ai_invalid_response',
            retryable: true,
            fallback_available: true,
        });

        await expect(rejectWithNormalizedError(error)).rejects.toMatchObject({
            normalized: true,
            status: 502,
            code: 'ai_invalid_response',
            retryable: true,
            fallbackAvailable: true,
            message: expect.stringContaining('the summary cited figure(s) not present in the source data'),
        });
    });

    it('keeps Laravel validation errors for inline form messages', async () => {
        const error = axiosError(422, { message: 'Invalid.', errors: { risk_components: ['The weights must total 100%.'] } });

        await expect(rejectWithNormalizedError(error)).rejects.toMatchObject({ status: 422, errors: { risk_components: ['The weights must total 100%.'] } });
    });

    it('reads the JSON message from a failed blob download', async () => {
        const error = axiosError(422, new Blob([JSON.stringify({ message: 'No performance data has been imported yet.' })], { type: 'application/json' }));

        await expect(rejectWithNormalizedError(error)).rejects.toMatchObject({ status: 422, message: 'No performance data has been imported yet.' });
    });

    it('passes cancellations through untouched', async () => {
        const cancellation = { name: 'CanceledError', code: 'ERR_CANCELED' };

        await expect(rejectWithNormalizedError(cancellation)).rejects.toBe(cancellation);
    });

    it('explains when the server cannot be reached', () => {
        expect(normalizeError({ message: 'Network Error' })).toMatchObject({ status: 0, message: 'The server could not be reached. Check your connection and try again.' });
    });
});
