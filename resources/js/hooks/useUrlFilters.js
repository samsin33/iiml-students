import { useCallback, useMemo } from 'react';
import { useSearchParams } from 'react-router';

/**
 * Filters stored in the URL query string so views are shareable and work with back/forward.
 *
 * @param {string[]} keys
 */
export function useUrlFilters(keys) {
    const [searchParams, setSearchParams] = useSearchParams();
    const serialized = searchParams.toString();

    const filters = useMemo(() => {
        const params = new URLSearchParams(serialized);

        return Object.fromEntries(keys.map((key) => [key, params.get(key) ?? '']));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [serialized, keys.join('|')]);

    const setFilters = useCallback(
        (changes) => {
            setSearchParams(
                (current) => {
                    const next = new URLSearchParams(current);

                    Object.entries(changes).forEach(([key, value]) => {
                        if (value === '' || value === null || value === undefined) {
                            next.delete(key);
                        } else {
                            next.set(key, String(value));
                        }
                    });

                    if (!('page' in changes)) {
                        next.delete('page');
                    }

                    return next;
                },
                { replace: true },
            );
        },
        [setSearchParams],
    );

    const resetFilters = useCallback(() => {
        setSearchParams(
            (current) => {
                const next = new URLSearchParams(current);
                keys.forEach((key) => next.delete(key));
                next.delete('page');

                return next;
            },
            { replace: true },
        );
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [setSearchParams, keys.join('|')]);

    const activeCount = Object.values(filters).filter((value) => value !== '').length;

    return { filters, setFilters, resetFilters, activeCount };
}
