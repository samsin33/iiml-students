export function PageHeader({ title, description, actions, eyebrow, children }) {
    return (
        <header className="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
            <div className="min-w-0">
                {eyebrow ? <p className="text-xs font-semibold tracking-wide text-indigo-600 uppercase">{eyebrow}</p> : null}
                <h1 className="mt-1 text-2xl font-semibold tracking-tight text-slate-900">{title}</h1>
                {description ? <p className="mt-1 max-w-3xl text-sm leading-6 text-slate-500">{description}</p> : null}
                {children}
            </div>
            {actions ? <div className="flex shrink-0 flex-wrap items-center gap-2">{actions}</div> : null}
        </header>
    );
}
