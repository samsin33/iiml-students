import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from './Button';

export function Pagination({ meta, onPageChange, label = 'records' }) {
    if (!meta || meta.total === 0) {
        return null;
    }

    const page = meta.current_page;
    const lastPage = meta.last_page;
    const from = meta.from ?? (page - 1) * meta.per_page + 1;
    const to = meta.to ?? Math.min(page * meta.per_page, meta.total);

    return (
        <nav className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-4 py-3" aria-label="Pagination">
            <p className="text-xs text-slate-500">
                Showing <span className="font-medium text-slate-700">{from}</span>–<span className="font-medium text-slate-700">{to}</span> of{' '}
                <span className="font-medium text-slate-700">{meta.total}</span> {label}
            </p>
            <div className="flex items-center gap-2">
                <Button variant="secondary" size="sm" icon={ChevronLeft} disabled={page <= 1} onClick={() => onPageChange(page - 1)} aria-label="Previous page">
                    Previous
                </Button>
                <span className="text-xs text-slate-500">
                    Page {page} of {lastPage}
                </span>
                <Button variant="secondary" size="sm" disabled={page >= lastPage} onClick={() => onPageChange(page + 1)} aria-label="Next page">
                    Next
                    <ChevronRight className="size-4" aria-hidden="true" />
                </Button>
            </div>
        </nav>
    );
}

/**
 * Client-side pagination helper for already-loaded lists.
 */
export function paginate(items, page, perPage) {
    const total = items.length;
    const lastPage = Math.max(1, Math.ceil(total / perPage));
    const current = Math.min(Math.max(1, page), lastPage);

    return {
        items: items.slice((current - 1) * perPage, current * perPage),
        meta: { current_page: current, last_page: lastPage, per_page: perPage, total },
    };
}
