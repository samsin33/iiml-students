import { getJson, postJson } from './api';

export const aiService = {
    status: (signal) => getJson('/ai/status', {}, signal).then((response) => response.data),
    testConnection: () => postJson('/ai/test-connection'),
    history: (params, signal) => getJson('/ai/recommendations', params, signal),
    latestForStudent: (id, signal) => getJson(`/ai/students/${id}/recommendations/latest`, {}, signal),
    generateForStudent: (id) => postJson(`/ai/students/${id}/recommendations`),
    fallbackForStudent: (id) => postJson(`/ai/students/${id}/recommendations/fallback`),
    latestForClass: (id, signal) => getJson(`/ai/classes/${id}/insights/latest`, {}, signal),
    generateForClass: (id) => postJson(`/ai/classes/${id}/insights`),
    fallbackForClass: (id) => postJson(`/ai/classes/${id}/insights/fallback`),
    latestForInstitution: (signal) => getJson('/ai/institution/insights/latest', {}, signal),
    generateForInstitution: () => postJson('/ai/institution/insights'),
    fallbackForInstitution: () => postJson('/ai/institution/insights/fallback'),
};
