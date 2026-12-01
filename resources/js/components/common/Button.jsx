import { Loader2 } from 'lucide-react';
import { Link } from 'react-router';

const VARIANTS = {
    primary: 'bg-indigo-600 text-white shadow-sm hover:bg-indigo-500 disabled:bg-indigo-300',
    secondary: 'bg-white text-slate-700 ring-1 ring-inset ring-slate-300 shadow-sm hover:bg-slate-50 disabled:text-slate-400',
    ghost: 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 disabled:text-slate-300',
    danger: 'bg-rose-600 text-white shadow-sm hover:bg-rose-500 disabled:bg-rose-300',
    subtle: 'bg-indigo-50 text-indigo-700 hover:bg-indigo-100 disabled:text-indigo-300',
};

const SIZES = {
    sm: 'h-8 gap-1.5 px-3 text-xs',
    md: 'h-9 gap-2 px-3.5 text-sm',
    lg: 'h-10 gap-2 px-4 text-sm',
};

export function buttonClasses({ variant = 'primary', size = 'md', className = '' } = {}) {
    return `inline-flex shrink-0 items-center justify-center rounded-lg font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-500 disabled:cursor-not-allowed ${VARIANTS[variant]} ${SIZES[size]} ${className}`;
}

export function Button({ variant = 'primary', size = 'md', icon: Icon, loading = false, className = '', children, type = 'button', disabled, ...props }) {
    return (
        <button type={type} className={buttonClasses({ variant, size, className })} disabled={disabled || loading} aria-busy={loading || undefined} {...props}>
            {loading ? <Loader2 className="size-4 animate-spin" aria-hidden="true" /> : Icon ? <Icon className="size-4" aria-hidden="true" /> : null}
            {children}
        </button>
    );
}

export function ButtonLink({ to, variant = 'primary', size = 'md', icon: Icon, className = '', children, ...props }) {
    return (
        <Link to={to} className={buttonClasses({ variant, size, className })} {...props}>
            {Icon ? <Icon className="size-4" aria-hidden="true" /> : null}
            {children}
        </Link>
    );
}
