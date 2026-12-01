import { downloadFile } from '../utils/download';

export const REPORTS = [
    { type: 'overview', path: '/reports/overview', title: 'Overall academic performance', description: 'KPIs, subject and class averages, assessment trend, weakest topics and key findings.', filterable: true },
    { type: 'student', path: (id) => `/reports/students/${id}`, title: 'Individual student report', description: 'One learner’s performance, history, learning gaps, risk factors and latest recommendations.', needs: 'student' },
    { type: 'class', path: (id) => `/reports/classes/${id}`, title: 'Class performance report', description: 'Subject averages and a student-by-student summary for one class.', needs: 'class', filterable: true },
    { type: 'subjects', path: '/reports/subjects', title: 'Subject performance report', description: 'Descriptive statistics for every subject and topic.', filterable: true },
    { type: 'learning-gaps', path: '/reports/learning-gaps', title: 'Learning gap report', description: 'Topics and student–topic gaps below the benchmark, with severity and evidence.', filterable: true },
    { type: 'attention', path: '/reports/attention', title: 'Students requiring attention', description: 'Students flagged by the attention rules, with the reasons for each flag.', filterable: true },
    { type: 'risk-analysis', path: '/reports/risk-analysis', title: 'Academic risk report', description: 'Rule-based risk scores, factor contributions, weights and thresholds.', filterable: true },
    { type: 'management-summary', path: '/reports/management-summary', title: 'AI-generated management summary', description: 'The latest institution-wide insight (Gemini or the labelled fallback) with KPIs.' },
];

export const reportService = {
    download: (path, params, format) => downloadFile(path, { ...params, format }),
};
