import { AlertCircle, Inbox, Loader2, RefreshCw } from 'lucide-react';
import { Button } from './Button';

export function Spinner({ className = 'size-5' }) {
    return <Loader2 className={`animate-spin text-indigo-500 ${className}`} aria-hidden="true" />;
}

export function LoadingState({ label = 'Loading…', rows = 3 }) {
    return (
        <div role="status" aria-live="polite" className="flex flex-col gap-3 p-5">
            <div className="flex items-center gap-2 text-sm text-slate-500">
                <Spinner className="size-4" />
                {label}
            </div>
            {Array.from({ length: rows }).map((_, index) => (
                <div key={index} className="h-3 animate-pulse rounded bg-slate-100" style={{ width: `${90 - index * 15}%` }} />
            ))}
        </div>
    );
}

export function PageLoading({ label = 'Loading…' }) {
    return (
        <div role="status" aria-live="polite" className="flex min-h-[40vh] items-center justify-center gap-2 text-sm text-slate-500">
            <Spinner />
            {label}
        </div>
    );
}

export function ErrorState({ error, title = 'Something went wrong', onRetry, compact = false }) {
    return (
        <div role="alert" className={`flex flex-col items-center justify-center gap-3 text-center ${compact ? 'p-5' : 'p-10'}`}>
            <span className="flex size-10 items-center justify-center rounded-full bg-rose-50 text-rose-600">
                <AlertCircle className="size-5" aria-hidden="true" />
            </span>
            <div>
                <p className="text-sm font-semibold text-slate-900">{title}</p>
                <p className="mt-1 max-w-md text-sm text-slate-500">{error?.message ?? 'The request failed.'}</p>
            </div>
            {onRetry ? (
                <Button variant="secondary" size="sm" icon={RefreshCw} onClick={onRetry}>
                    Try again
                </Button>
            ) : null}
        </div>
    );
}

export function EmptyState({ icon: Icon = Inbox, title, description, actions, compact = false }) {
    return (
        <div className={`flex flex-col items-center justify-center gap-3 text-center ${compact ? 'p-6' : 'p-12'}`}>
            <span className="flex size-12 items-center justify-center rounded-full bg-indigo-50 text-indigo-500">
                <Icon className="size-6" aria-hidden="true" />
            </span>
            <div>
                <p className="text-sm font-semibold text-slate-900">{title}</p>
                {description ? <p className="mt-1 max-w-md text-sm leading-6 text-slate-500">{description}</p> : null}
            </div>
            {actions ? <div className="mt-1 flex flex-wrap items-center justify-center gap-2">{actions}</div> : null}
        </div>
    );
}

/**
 * Render loading / error / content consistently for a useApi() result.
 * While refetching with data already present, the content stays visible at reduced opacity.
 */
export function AsyncContent({ state, loadingLabel, errorTitle, children }) {
    const { data, error, loading, reload } = state;

    if (loading && data === null) {
        return <LoadingState label={loadingLabel} />;
    }

    if (error && data === null) {
        return <ErrorState error={error} title={errorTitle} onRetry={reload} />;
    }

    if (data === null) {
        return null;
    }

    return (
        <div className={`transition-opacity ${loading ? 'pointer-events-none opacity-60' : ''}`} aria-busy={loading || undefined}>
            {children(data)}
        </div>
    );
}
