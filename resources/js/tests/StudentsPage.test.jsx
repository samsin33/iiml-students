import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import StudentsPage from '../pages/StudentsPage';
import { lookupService } from '../services/lookupService';
import { studentService } from '../services/studentService';
import { lookups, paginated, studentRow } from './fixtures';
import { renderPage } from './utils';

vi.mock('../services/lookupService', () => ({ lookupService: { get: vi.fn() } }));
vi.mock('../services/studentService', () => ({ studentService: { list: vi.fn() } }));
vi.mock('../services/reportService', () => ({ reportService: { download: vi.fn() } }));

describe('StudentsPage', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        lookupService.get.mockResolvedValue(lookups);
        studentService.list.mockResolvedValue(paginated([studentRow(), studentRow({ id: 1, student_code: 'STU1001', name: 'Aarav Sharma', risk_category: 'low', requires_attention: false })]));
    });

    it('lists students with their analytics', async () => {
        renderPage(<StudentsPage />, { path: '/students', route: '/students' });

        const link = await screen.findByRole('link', { name: /Kavya Gupta/ });
        const row = link.closest('tr');

        expect(link).toHaveAttribute('href', '/students/12');
        expect(within(row).getByText('28.5%')).toBeInTheDocument();
        expect(within(row).getByText('41.3')).toBeInTheDocument();
        expect(within(row).getByText('Moderate risk')).toBeInTheDocument();
        expect(within(row).getByText('Well Below Benchmark')).toBeInTheDocument();
        expect(screen.getByText('Showing', { exact: false })).toBeInTheDocument();
    });

    it('searches by name or ID after the user stops typing', async () => {
        const user = userEvent.setup();
        renderPage(<StudentsPage />, { path: '/students', route: '/students' });
        await screen.findByRole('link', { name: /Kavya Gupta/ });

        await user.type(screen.getByRole('searchbox', { name: 'Search students by name or ID' }), 'STU10');

        await waitFor(() => expect(studentService.list).toHaveBeenLastCalledWith(expect.objectContaining({ search: 'STU10' }), expect.anything()));
    });

    it('filters by class and risk category', async () => {
        const user = userEvent.setup();
        renderPage(<StudentsPage />, { path: '/students', route: '/students' });
        await screen.findByRole('link', { name: /Kavya Gupta/ });

        await user.selectOptions(screen.getByLabelText('Class'), '2');
        await user.selectOptions(screen.getByLabelText('Risk category'), 'high');

        await waitFor(() => expect(studentService.list).toHaveBeenLastCalledWith(expect.objectContaining({ class_id: '2', risk_category: 'high' }), expect.anything()));
    });

    it('sorts by a column when its header is clicked', async () => {
        const user = userEvent.setup();
        renderPage(<StudentsPage />, { path: '/students', route: '/students' });
        await screen.findByRole('link', { name: /Kavya Gupta/ });

        await user.click(screen.getByRole('button', { name: /Risk score/i }));

        await waitFor(() => expect(studentService.list).toHaveBeenLastCalledWith(expect.objectContaining({ sort: 'risk_score', direction: 'desc' }), expect.anything()));
    });
});
