import { getJson } from './api';

const fetchData = (path) => (filters, signal) => getJson(`/analytics/${path}`, filters, signal).then((response) => response.data);

export const analyticsService = {
    overview: fetchData('overview'),
    subjects: fetchData('subjects'),
    classes: fetchData('classes'),
    trends: fetchData('trends'),
    learningGaps: fetchData('learning-gaps'),
    riskDistribution: fetchData('risk-distribution'),
    anomalies: fetchData('anomalies'),
    correlations: fetchData('correlations'),
};
