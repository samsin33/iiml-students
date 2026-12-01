import { AlertCircle, CheckCircle2, Info, X } from 'lucide-react';
import { createContext, useCallback, useContext, useMemo, useRef, useState } from 'react';

const ToastContext = createContext(null);

const STYLES = {
    success: ['text-emerald-600', CheckCircle2],
    error: ['text-rose-600', AlertCircle],
    info: ['text-indigo-600', Info],
};

export function ToastProvider({ children }) {
    const [toasts, setToasts] = useState([]);
    const counter = useRef(0);

    const dismiss = useCallback((id) => setToasts((current) => current.filter((toast) => toast.id !== id)), []);

    const push = useCallback(
        (type, message, { title, duration = 5000 } = {}) => {
            counter.current += 1;
            const id = counter.current;
            setToasts((current) => [...current.slice(-3), { id, type, message, title }]);

            if (duration) {
                setTimeout(() => dismiss(id), duration);
            }
        },
        [dismiss],
    );

    const api = useMemo(
        () => ({
            success: (message, options) => push('success', message, options),
            error: (message, options) => push('error', message, { duration: 8000, ...options }),
            info: (message, options) => push('info', message, options),
        }),
        [push],
    );

    return (
        <ToastContext.Provider value={api}>
            {children}
            <div aria-live="polite" className="pointer-events-none fixed inset-x-0 bottom-0 z-[60] flex flex-col items-center gap-2 p-4 sm:items-end">
                {toasts.map((toast) => {
                    const [color, Icon] = STYLES[toast.type];

                    return (
                        <div key={toast.id} role={toast.type === 'error' ? 'alert' : 'status'} className="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-xl bg-white p-4 shadow-lg ring-1 ring-slate-200">
                            <Icon className={`mt-0.5 size-5 shrink-0 ${color}`} aria-hidden="true" />
                            <div className="min-w-0 flex-1">
                                {toast.title ? <p className="text-sm font-semibold text-slate-900">{toast.title}</p> : null}
                                <p className="text-sm text-slate-600">{toast.message}</p>
                            </div>
                            <button type="button" onClick={() => dismiss(toast.id)} className="rounded text-slate-400 hover:text-slate-600" aria-label="Dismiss notification">
                                <X className="size-4" aria-hidden="true" />
                            </button>
                        </div>
                    );
                })}
            </div>
        </ToastContext.Provider>
    );
}

export function useToast() {
    const context = useContext(ToastContext);

    if (!context) {
        throw new Error('useToast must be used inside <ToastProvider>.');
    }

    return context;
}
