import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { RouterProvider } from 'react-router/dom';
import { ToastProvider } from './components/common/Toast';
import { LookupsProvider } from './hooks/useLookups';
import { createAppRouter } from './router';

const router = createAppRouter();

createRoot(document.getElementById('app')).render(
    <StrictMode>
        <ToastProvider>
            <LookupsProvider>
                <RouterProvider router={router} />
            </LookupsProvider>
        </ToastProvider>
    </StrictMode>,
);
