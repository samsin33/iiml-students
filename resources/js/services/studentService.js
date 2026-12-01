import { getJson } from './api';

export const studentService = {
    list: (params, signal) => getJson('/students', params, signal),
    show: (id, signal) => getJson(`/students/${id}`, {}, signal).then((response) => response.data),
    performance: (id, signal) => getJson(`/students/${id}/performance`, {}, signal).then((response) => response.data),
};
