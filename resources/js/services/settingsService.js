import { api, getJson, postJson } from './api';

export const settingsService = {
    get: (signal) => getJson('/settings', {}, signal).then((response) => response.data),
    update: (settings) => api.put('/settings', settings).then((response) => response.data),
    reset: () => postJson('/settings/reset'),
};
