import { screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import LearningGapsPage from '../pages/LearningGapsPage';
import { analyticsService } from '../services/analyticsService';
import { lookupService } from '../services/lookupService';
import { lookups } from './fixtures';
import { renderPage } from './utils';

vi.mock('../services/lookupService', () => ({ lookupService: { get: vi.fn() } }));
vi.mock('../services/analyticsService', () => ({ analyticsService: { learningGaps: vi.fn() } }));
vi.mock('../services/reportService', () => ({ reportService: { download: vi.fn() } }));

const gaps = {
    has_data: true,
    benchmark: 70,
    bands: [
        { severity: 'low', label: 'Low', from: 60, to: 70 },
        { severity: 'moderate', label: 'Moderate', from: 40, to: 60 },
        { severity: 'high', label: 'High', from: 0, to: 40 },
    ],
    summary: { total_gaps: 254, by_severity: { low: 150, moderate: 49, high: 55 }, students_assessed: 36, students_with_gaps: 31, topics_below_benchmark: 10, topics_assessed: 12 },
    topic_gaps: [{ id: 1, subject: 'Science', topic: 'Electricity', average: 58.1, median: 60, gap: 11.9, severity: 'moderate', students_assessed: 36, students_below_benchmark: 29, percent_below_benchmark: 80.6 }],
    subject_gaps: [{ id: 2, subject: 'Science', topic: null, average: 61.3, gap: 8.7, severity: 'low', students_assessed: 36, students_below_benchmark: 29, percent_below_benchmark: 80.6 }],
    subject_severity: [{ subject_id: 2, subject: 'Science', low: 41, moderate: 21, high: 18 }],
    improvement_opportunities: [],
    below_class_average: [],
    declines: [],
    student_gaps: {
        data: [{ student_id: 14, student_code: 'STU1014', student_name: 'Tara Desai', class_name: 'Grade 10-B', subject_id: 1, subject: 'Mathematics', topic_id: 3, topic: 'Statistics', score_percentage: 13.75, benchmark: 70, class_average: 63.78, gap: 56.25, severity: 'high', severity_label: 'High', evidence: 'Topic average 13.8% across 4 assessment(s); benchmark 70%.' }],
        meta: { current_page: 1, per_page: 20, total: 254, last_page: 13 },
    },
    caveat: 'Learning gaps show where observed performance is below the configured benchmark. Low marks alone do not identify the cause.',
};

describe('LearningGapsPage', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        lookupService.get.mockResolvedValue(lookups);
        analyticsService.learningGaps.mockResolvedValue(gaps);
    });

    it('shows severity counts, the caveat and student gaps with evidence', async () => {
        renderPage(<LearningGapsPage />, { path: '/learning-gaps', route: '/learning-gaps' });

        expect(await screen.findByText('Student learning gaps (254)')).toBeInTheDocument();
        expect(screen.getByText(/Low marks alone do not identify the cause/)).toBeInTheDocument();

        const row = screen.getByRole('link', { name: 'Tara Desai' }).closest('tr');
        expect(within(row).getByText('Statistics')).toBeInTheDocument();
        expect(within(row).getByText('56.3 pp')).toBeInTheDocument();
        expect(within(row).getByText('High')).toBeInTheDocument();
        expect(within(row).getByText(/Topic average 13.8%/)).toBeInTheDocument();
    });
});
