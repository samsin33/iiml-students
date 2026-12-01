import { getJson } from './api';

export const dashboardService = {
    get: (filters, signal) => getJson('/dashboard', filters, signal).then((response) => response.data),
};
