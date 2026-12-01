import { Info } from 'lucide-react';
import { useId, useState } from 'react';

/**
 * Small accessible tooltip on an info icon (hover and keyboard focus).
 */
export function InfoTip({ text, label = 'More information' }) {
    const id = useId();
    const [open, setOpen] = useState(false);

    return (
        <span className="relative inline-flex">
            <button
                type="button"
                className="inline-flex rounded text-slate-400 hover:text-slate-600"
                aria-label={label}
                aria-describedby={open ? id : undefined}
                onMouseEnter={() => setOpen(true)}
                onMouseLeave={() => setOpen(false)}
                onFocus={() => setOpen(true)}
                onBlur={() => setOpen(false)}
            >
                <Info className="size-3.5" aria-hidden="true" />
            </button>
            {open ? (
                <span
                    id={id}
                    role="tooltip"
                    className="absolute bottom-full left-1/2 z-50 mb-2 w-64 -translate-x-1/2 rounded-lg bg-slate-900 px-3 py-2 text-xs leading-5 font-normal text-white shadow-lg"
                >
                    {text}
                </span>
            ) : null}
        </span>
    );
}
