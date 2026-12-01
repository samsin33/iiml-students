import { createContext, useCallback, useContext, useMemo } from 'react';
import { lookupService } from '../services/lookupService';
import { useApi } from './useApi';

const LookupsContext = createContext(null);

/**
 * Shared filter options and application metadata, refreshed after imports and settings changes.
 */
export function LookupsProvider({ children }) {
    const { data, error, loading, reload } = useApi((signal) => lookupService.get(signal), []);
    const refresh = useCallback(() => reload(), [reload]);

    const value = useMemo(
        () => ({
            lookups: data,
            loading,
            error,
            refresh,
            classNames: (data?.classes ?? []).map((item) => item.name),
            subjectNames: (data?.subjects ?? []).map((item) => item.name),
        }),
        [data, loading, error, refresh],
    );

    return <LookupsContext.Provider value={value}>{children}</LookupsContext.Provider>;
}

export function useLookups() {
    const context = useContext(LookupsContext);

    if (!context) {
        throw new Error('useLookups must be used inside <LookupsProvider>.');
    }

    return context;
}
