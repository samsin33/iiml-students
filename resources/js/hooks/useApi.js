import { useCallback, useEffect, useRef, useState } from 'react';
import { isCancellation, normalizeError } from '../services/api';

/**
 * Fetch data with loading/error state. While refetching, the previous data is kept
 * (rendered at reduced opacity by callers) instead of flashing a skeleton.
 *
 * @param {(signal: AbortSignal) => Promise<any>} fetcher
 * @param {any[]} deps
 */
export function useApi(fetcher, deps = [], { enabled = true } = {}) {
    const [data, setData] = useState(null);
    const [error, setError] = useState(null);
    const [loading, setLoading] = useState(enabled);
    const [reloadKey, setReloadKey] = useState(0);
    const fetcherRef = useRef(fetcher);
    fetcherRef.current = fetcher;

    useEffect(() => {
        if (!enabled) {
            setLoading(false);

            return undefined;
        }

        const controller = new AbortController();
        setLoading(true);
        setError(null);

        fetcherRef
            .current(controller.signal)
            .then((result) => {
                setData(result);
                setLoading(false);
            })
            .catch((caught) => {
                if (isCancellation(caught)) {
                    return;
                }

                setError(normalizeError(caught));
                setLoading(false);
            });

        return () => controller.abort();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [...deps, reloadKey, enabled]);

    const reload = useCallback(() => setReloadKey((key) => key + 1), []);

    return { data, error, loading, reload, setData };
}
