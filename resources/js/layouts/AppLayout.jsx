import { GraduationCap, Menu, Sparkles, Upload, X } from 'lucide-react';
import { Suspense, useEffect, useState } from 'react';
import { Link, NavLink, Outlet, useLocation } from 'react-router';
import { ButtonLink } from '../components/common/Button';
import { PageLoading } from '../components/common/States';
import { useApi } from '../hooks/useApi';
import { useLookups } from '../hooks/useLookups';
import { aiService } from '../services/aiService';
import { NAVIGATION } from '../utils/constants';
import { StudentSearch } from './StudentSearch';

function Sidebar({ open, onClose }) {
    const { lookups } = useLookups();

    return (
        <>
            <div className={`fixed inset-0 z-40 bg-slate-900/60 lg:hidden ${open ? 'block' : 'hidden'}`} onClick={onClose} aria-hidden="true" />
            <aside
                className={`fixed inset-y-0 left-0 z-50 flex w-64 flex-col bg-navy-900 text-slate-300 transition-transform lg:translate-x-0 ${open ? 'translate-x-0' : '-translate-x-full'}`}
                aria-label="Main navigation"
            >
                <div className="flex h-16 items-center justify-between gap-3 border-b border-white/10 px-5">
                    <Link to="/" className="flex items-center gap-2.5">
                        <span className="flex size-9 items-center justify-center rounded-lg bg-indigo-500 text-white">
                            <GraduationCap className="size-5" aria-hidden="true" />
                        </span>
                        <span className="leading-tight">
                            <span className="block text-sm font-semibold text-white">Learning Gap</span>
                            <span className="block text-xs text-slate-400">Analyzer</span>
                        </span>
                    </Link>
                    <button type="button" onClick={onClose} className="rounded p-1 text-slate-400 hover:text-white lg:hidden" aria-label="Close navigation">
                        <X className="size-5" aria-hidden="true" />
                    </button>
                </div>
                <nav className="flex-1 overflow-y-auto px-3 py-4">
                    <ul className="flex flex-col gap-0.5">
                        {NAVIGATION.map((item) => (
                            <li key={item.to}>
                                <NavLink
                                    to={item.to}
                                    end={item.end}
                                    className={({ isActive }) =>
                                        `flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors ${
                                            isActive ? 'bg-white/10 text-white shadow-[inset_3px_0_0_0_#818cf8]' : 'text-slate-300 hover:bg-white/5 hover:text-white'
                                        }`
                                    }
                                >
                                    <item.icon className="size-[18px] shrink-0" aria-hidden="true" />
                                    {item.label}
                                </NavLink>
                            </li>
                        ))}
                    </ul>
                </nav>
                <div className="border-t border-white/10 px-5 py-4">
                    <p className="truncate text-xs font-medium text-slate-200">{lookups?.institution_name ?? '—'}</p>
                    <p className="mt-0.5 text-[11px] leading-4 text-slate-500">Student Performance &amp; Learning Gap Analyzer · explainable analytics + Generative AI</p>
                </div>
            </aside>
        </>
    );
}

function AiStatusChip() {
    const location = useLocation();
    const { data } = useApi((signal) => aiService.status(signal), [location.pathname === '/settings' || location.pathname === '/ai' ? location.key : 'static']);

    if (!data) {
        return null;
    }

    const tone = data.ready ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : 'bg-amber-50 text-amber-800 ring-amber-600/25';
    const label = data.ready ? 'Gemini ready' : data.status === 'disabled' ? 'AI disabled' : 'AI not configured';

    return (
        <Link to="/ai" title={data.message} className={`hidden items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset sm:inline-flex ${tone}`}>
            <Sparkles className="size-3.5" aria-hidden="true" />
            {label}
        </Link>
    );
}

export function AppLayout() {
    const [open, setOpen] = useState(false);
    const location = useLocation();

    useEffect(() => setOpen(false), [location.pathname]);

    useEffect(() => {
        window.scrollTo?.(0, 0);
    }, [location.pathname]);

    return (
        <div className="min-h-screen bg-slate-50">
            <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[70] focus:rounded focus:bg-white focus:px-3 focus:py-2 focus:text-sm">
                Skip to content
            </a>
            <Sidebar open={open} onClose={() => setOpen(false)} />
            <div className="lg:pl-64">
                <header className="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-6 lg:px-8">
                    <button type="button" onClick={() => setOpen(true)} className="rounded-lg p-2 text-slate-500 hover:bg-slate-100 lg:hidden" aria-label="Open navigation">
                        <Menu className="size-5" aria-hidden="true" />
                    </button>
                    <StudentSearch />
                    <div className="ml-auto flex items-center gap-3">
                        <AiStatusChip />
                        <ButtonLink to="/upload" icon={Upload} size="sm" className="hidden sm:inline-flex">
                            Upload dataset
                        </ButtonLink>
                    </div>
                </header>
                <main id="main" className="mx-auto max-w-[1440px] px-4 py-6 sm:px-6 lg:px-8">
                    <Suspense fallback={<PageLoading />}>
                        <Outlet />
                    </Suspense>
                </main>
            </div>
        </div>
    );
}
