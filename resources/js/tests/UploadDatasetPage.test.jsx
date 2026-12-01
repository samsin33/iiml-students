import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import UploadDatasetPage from '../pages/UploadDatasetPage';
import { importService } from '../services/importService';
import { lookupService } from '../services/lookupService';
import { lookups } from './fixtures';
import { renderPage } from './utils';

vi.mock('../services/lookupService', () => ({ lookupService: { get: vi.fn() } }));
vi.mock('../services/importService', () => ({
    importService: { upload: vi.fn(), importSample: vi.fn(), errorReportUrl: (id) => `/imports/${id}/errors/export` },
}));

const importResult = {
    message: 'Import #7 processed: 22 row(s) imported, 3 rejected, 1 warning(s).',
    data: {
        id: 7,
        original_filename: 'results.csv',
        file_type: 'csv',
        file_size: 2048,
        source: 'upload',
        status: 'completed_with_errors',
        status_label: 'Completed with issues',
        summary: { total_rows: 25, imported_rows: 22, rejected_rows: 3, duplicate_rows: 1, invalid_rows: 2, blank_rows: 0, missing_value_warnings: 1, warning_count: 1 },
        details: { students_created: 5, assessments_created: 1, metric_conflicts: 0 },
        failure_reason: null,
        error_preview: [{ id: 1, row_number: 5, severity: 'error', type: 'score_exceeds_max', type_label: 'Score exceeds maximum', column: 'score', value: '25', message: 'Score 25 exceeds the maximum score 20.' }],
        created_at: '2026-11-20T10:00:00Z',
        completed_at: '2026-11-20T10:00:01Z',
    },
};

describe('UploadDatasetPage', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        lookupService.get.mockResolvedValue(lookups);
    });

    it('uploads the selected file and shows the import summary with rejected rows', async () => {
        importService.upload.mockResolvedValue(importResult);
        const user = userEvent.setup();
        renderPage(<UploadDatasetPage />);

        const file = new File(['student_id\n'], 'results.csv', { type: 'text/csv' });
        await user.upload(await screen.findByLabelText(/drag and drop your dataset here/i), file);
        expect(screen.getByText('results.csv')).toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'Validate and import' }));

        expect(importService.upload).toHaveBeenCalledWith(file, expect.any(Function));
        expect(await screen.findByText('Import #7: results.csv')).toBeInTheDocument();
        expect(screen.getByText('Rejected rows')).toBeInTheDocument();
        expect(screen.getByText('22')).toBeInTheDocument();
        expect(screen.getByText('Score 25 exceeds the maximum score 20.')).toBeInTheDocument();
    });

    it('rejects unsupported file types before uploading', async () => {
        const user = userEvent.setup({ applyAccept: false });
        renderPage(<UploadDatasetPage />);

        await user.upload(await screen.findByLabelText(/drag and drop your dataset here/i), new File(['x'], 'notes.pdf', { type: 'application/pdf' }));

        expect(screen.getByRole('alert')).toHaveTextContent('“notes.pdf” is not supported. Choose a .csv or .xlsx file.');
        expect(screen.getByRole('button', { name: 'Validate and import' })).toBeDisabled();
        expect(importService.upload).not.toHaveBeenCalled();
    });

    it('shows the server reason when the whole file fails validation', async () => {
        importService.upload.mockRejectedValue({
            normalized: true,
            status: 422,
            message: 'The file could not be imported: The file is missing required column(s): score.',
            errors: {},
            data: { ...importResult, message: 'The file could not be imported.', data: { ...importResult.data, status: 'failed', failure_reason: 'The file is missing required column(s): score.', error_preview: [] } },
        });
        const user = userEvent.setup();
        renderPage(<UploadDatasetPage />);

        await user.upload(await screen.findByLabelText(/drag and drop your dataset here/i), new File(['a'], 'bad.csv', { type: 'text/csv' }));
        await user.click(screen.getByRole('button', { name: 'Validate and import' }));

        expect(await screen.findByText(/The file is missing required column\(s\): score\. No records were stored/)).toBeInTheDocument();
    });
});
