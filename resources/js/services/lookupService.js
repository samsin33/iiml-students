import { getJson } from './api';

export const lookupService = {
    get: (signal) => getJson('/lookups', {}, signal).then((response) => response.data),
};
