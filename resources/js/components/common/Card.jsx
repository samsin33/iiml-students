export function Card({ className = '', children, ...props }) {
    return (
        <section className={`rounded-xl bg-white shadow-sm ring-1 ring-slate-200/80 ${className}`} {...props}>
            {children}
        </section>
    );
}

export function CardHeader({ title, description, actions, icon: Icon, className = '' }) {
    return (
        <div className={`flex items-start justify-between gap-3 border-b border-slate-100 px-5 py-4 ${className}`}>
            <div className="flex min-w-0 flex-1 items-start gap-3">
                {Icon ? (
                    <span className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                        <Icon className="size-4" aria-hidden="true" />
                    </span>
                ) : null}
                <div className="min-w-0">
                    <h2 className="text-sm font-semibold text-slate-900">{title}</h2>
                    {description ? <p className="mt-0.5 text-xs leading-5 text-slate-500">{description}</p> : null}
                </div>
            </div>
            {actions ? <div className="flex shrink-0 flex-wrap items-center justify-end gap-2">{actions}</div> : null}
        </div>
    );
}

export function CardBody({ className = '', children }) {
    return <div className={`px-5 py-4 ${className}`}>{children}</div>;
}
