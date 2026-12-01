import { render } from '@testing-library/react';
import { createMemoryRouter } from 'react-router';
import { RouterProvider } from 'react-router/dom';
import { ToastProvider } from '../components/common/Toast';
import { LookupsProvider } from '../hooks/useLookups';

/**
 * Render a page inside the same providers the application uses, on a memory router.
 */
export function renderPage(element, { path = '/', route = '/' } = {}) {
    const router = createMemoryRouter([{ path, element }, { path: '*', element: <p>Other page</p> }], { initialEntries: [route] });

    return { router, ...render(
        <ToastProvider>
            <LookupsProvider>
                <RouterProvider router={router} />
            </LookupsProvider>
        </ToastProvider>,
    ) };
}
