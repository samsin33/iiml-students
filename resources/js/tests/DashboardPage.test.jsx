import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import DashboardPage from '../pages/DashboardPage';
import { dashboardService } from '../services/dashboardService';
import { importService } from '../services/importService';
import { lookupService } from '../services/lookupService';
import { dashboard, lookups } from './fixtures';
import { renderPage } from './utils';

vi.mock('../services/dashboardService', () => ({ dashboardService: { get: vi.fn() } }));
vi.mock('../services/lookupService', () => ({ lookupService: { get: vi.fn() } }));
vi.mock('../services/importService', () => ({ importService: { importSample: vi.fn() } }));

describe('DashboardPage', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        lookupService.get.mockResolvedValue(lookups);
    });

    it('renders the KPIs calculated by the API', async () => {
        dashboardService.get.mockResolvedValue(dashboard);

        renderPage(<DashboardPage />);

        const students = await screen.findByText('Total students');
        expect(within(students.closest('div').parentElement).getByText('36')).toBeInTheDocument();
        expect(screen.getByText('65.3%')).toBeInTheDocument();
        expect(screen.getByText('81.5%')).toBeInTheDocument();
        expect(screen.getByText('Students requiring attention')).toBeInTheDocument();
        expect(screen.getByText('Subject-wise average performance')).toBeInTheDocument();
        const riskCard = screen.getByText('Student risk distribution').closest('section');
        expect(within(riskCard).getByText('Low Risk')).toBeInTheDocument();
        expect(within(riskCard).getByText('32')).toBeInTheDocument();
    });

    it('offers a table view for every chart', async () => {
        dashboardService.get.mockResolvedValue(dashboard);
        const user = userEvent.setup();

        renderPage(<DashboardPage />);

        const card = (await screen.findByText('Subject-wise learning gaps')).closest('section');
        await user.click(within(card).getByRole('button', { name: 'Table' }));

        expect(within(card).getByRole('table')).toBeInTheDocument();
        expect(within(card).getByRole('cell', { name: '46' })).toBeInTheDocument();
    });

    it('shows the empty state with import actions when no dataset exists', async () => {
        dashboardService.get.mockResolvedValue({ has_data: false, benchmark: 70 });
        importService.importSample.mockResolvedValue({ message: 'Import #1 processed.', data: {} });
        const user = userEvent.setup();

        renderPage(<DashboardPage />);

        expect(await screen.findByText('No dataset imported yet')).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'Import sample dataset' }));

        expect(importService.importSample).toHaveBeenCalledTimes(1);
        expect(await screen.findByText('Import #1 processed.')).toBeInTheDocument();
    });

    it('shows an error state with a retry action when the API fails', async () => {
        dashboardService.get.mockRejectedValueOnce({ normalized: true, status: 500, message: 'Server error.', errors: {} }).mockResolvedValue(dashboard);
        const user = userEvent.setup();

        renderPage(<DashboardPage />);

        expect(await screen.findByText('Server error.')).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'Try again' }));

        expect(await screen.findByText('65.3%')).toBeInTheDocument();
    });
});
