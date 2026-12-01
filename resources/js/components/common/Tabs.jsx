import { useId } from 'react';

/**
 * Accessible tab list (arrow keys move between tabs).
 */
export function Tabs({ tabs, active, onChange, label = 'Sections' }) {
    const id = useId();

    const onKeyDown = (event, index) => {
        if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') {
            return;
        }

        const next = (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
        onChange(tabs[next].id);
        document.getElementById(`${id}-${tabs[next].id}`)?.focus();
    };

    return (
        <div role="tablist" aria-label={label} className="-mb-px flex gap-1 overflow-x-auto border-b border-slate-200">
            {tabs.map((tab, index) => {
                const selected = tab.id === active;

                return (
                    <button
                        key={tab.id}
                        id={`${id}-${tab.id}`}
                        type="button"
                        role="tab"
                        aria-selected={selected}
                        tabIndex={selected ? 0 : -1}
                        onClick={() => onChange(tab.id)}
                        onKeyDown={(event) => onKeyDown(event, index)}
                        className={`flex shrink-0 items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium whitespace-nowrap transition-colors ${
                            selected ? 'border-indigo-600 text-indigo-700' : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700'
                        }`}
                    >
                        {tab.icon ? <tab.icon className="size-4" aria-hidden="true" /> : null}
                        {tab.label}
                        {tab.count !== undefined ? <span className="rounded-full bg-slate-100 px-1.5 text-xs text-slate-600">{tab.count}</span> : null}
                    </button>
                );
            })}
        </div>
    );
}
