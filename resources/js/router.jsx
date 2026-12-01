import { lazy } from 'react';
import { createBrowserRouter, isRouteErrorResponse, Link, useRouteError } from 'react-router';
import { AppLayout } from './layouts/AppLayout';

const DashboardPage = lazy(() => import('./pages/DashboardPage'));
const UploadDatasetPage = lazy(() => import('./pages/UploadDatasetPage'));
const ImportHistoryPage = lazy(() => import('./pages/ImportHistoryPage'));
const ImportDetailPage = lazy(() => import('./pages/ImportDetailPage'));
const StudentsPage = lazy(() => import('./pages/StudentsPage'));
const StudentDetailPage = lazy(() => import('./pages/StudentDetailPage'));
const PerformanceAnalyticsPage = lazy(() => import('./pages/PerformanceAnalyticsPage'));
const LearningGapsPage = lazy(() => import('./pages/LearningGapsPage'));
const RiskAnalysisPage = lazy(() => import('./pages/RiskAnalysisPage'));
const AiRecommendationsPage = lazy(() => import('./pages/AiRecommendationsPage'));
const ReportsPage = lazy(() => import('./pages/ReportsPage'));
const SettingsPage = lazy(() => import('./pages/SettingsPage'));
const NotFoundPage = lazy(() => import('./pages/NotFoundPage'));

function RouteError() {
    const error = useRouteError();
    const message = isRouteErrorResponse(error) ? `${error.status} ${error.statusText}` : (error?.message ?? 'Unexpected error');

    return (
        <div className="flex min-h-screen flex-col items-center justify-center gap-3 bg-slate-50 p-6 text-center">
            <h1 className="text-lg font-semibold text-slate-900">This page could not be displayed</h1>
            <p className="max-w-md text-sm text-slate-500">{message}</p>
            <Link to="/" className="text-sm font-medium text-indigo-600 hover:text-indigo-500">
                Back to the dashboard
            </Link>
        </div>
    );
}

export const routes = [
    {
        path: '/',
        element: <AppLayout />,
        errorElement: <RouteError />,
        children: [
            { index: true, element: <DashboardPage /> },
            { path: 'upload', element: <UploadDatasetPage /> },
            { path: 'imports', element: <ImportHistoryPage /> },
            { path: 'imports/:id', element: <ImportDetailPage /> },
            { path: 'students', element: <StudentsPage /> },
            { path: 'students/:id', element: <StudentDetailPage /> },
            { path: 'analytics', element: <PerformanceAnalyticsPage /> },
            { path: 'learning-gaps', element: <LearningGapsPage /> },
            { path: 'risk', element: <RiskAnalysisPage /> },
            { path: 'ai', element: <AiRecommendationsPage /> },
            { path: 'reports', element: <ReportsPage /> },
            { path: 'settings', element: <SettingsPage /> },
            { path: '*', element: <NotFoundPage /> },
        ],
    },
];

export function createAppRouter() {
    return createBrowserRouter(routes);
}
