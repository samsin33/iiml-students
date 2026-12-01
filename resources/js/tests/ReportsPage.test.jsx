import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import ReportsPage from '../pages/ReportsPage';
import { lookupService } from '../services/lookupService';
import { reportService } from '../services/reportService';
import { studentService } from '../services/studentService';
import { lookups, paginated, studentRow } from './fixtures';
import { renderPage } from './utils';

vi.mock('../services/lookupService', () => ({ lookupService: { get: vi.fn() } }));
vi.mock('../services/studentService', () => ({ studentService: { list: vi.fn() } }));
vi.mock('../services/reportService', async (importOriginal) => {
    const original = await importOriginal();

    return { ...original, reportService: { download: vi.fn() } };
});

describe('ReportsPage', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        lookupService.get.mockResolvedValue(lookups);
        studentService.list.mockResolvedValue(paginated([studentRow()]));
        reportService.download.mockResolvedValue('overview-report-2026-11-20.pdf');
    });

    it('downloads a report in the chosen format with the applied filters', async () => {
        const user = userEvent.setup();
        renderPage(<ReportsPage />, { path: '/reports', route: '/reports?class_id=2' });

        const card = (await screen.findByText('Overall academic performance')).closest('section');
        await user.click(within(card).getByRole('button', { name: 'PDF' }));

        expect(reportService.download).toHaveBeenCalledWith('/reports/overview', expect.objectContaining({ class_id: '2' }), 'pdf');
        expect(await screen.findByText('overview-report-2026-11-20.pdf downloaded.')).toBeInTheDocument();
    });

    it('requires a student before downloading the individual report', async () => {
        const user = userEvent.setup();
        renderPage(<ReportsPage />, { path: '/reports', route: '/reports' });

        const card = (await screen.findByText('Individual student report')).closest('section');
        expect(within(card).getByRole('button', { name: 'CSV' })).toBeDisabled();

        await within(card).findByRole('option', { name: 'Kavya Gupta (STU1012)' });
        await user.selectOptions(within(card).getByLabelText('Student'), '12');
        await user.click(within(card).getByRole('button', { name: 'CSV' }));

        expect(reportService.download).toHaveBeenCalledWith('/reports/students/12', {}, 'csv');
    });

    it('reports a failed download to the user', async () => {
        reportService.download.mockRejectedValue({ normalized: true, status: 422, message: 'No performance data has been imported yet.' });
        const user = userEvent.setup();
        renderPage(<ReportsPage />, { path: '/reports', route: '/reports' });

        const card = (await screen.findByText('Academic risk report')).closest('section');
        await user.click(within(card).getByRole('button', { name: 'PDF' }));

        expect(await screen.findByText('No performance data has been imported yet.')).toBeInTheDocument();
    });
});
