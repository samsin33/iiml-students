import { api, getJson, postJson } from './api';

export const importService = {
    list: (params, signal) => getJson('/imports', params, signal),
    show: (id, signal) => getJson(`/imports/${id}`, {}, signal).then((response) => response.data),
    issues: (id, params, signal) => getJson(`/imports/${id}/errors`, params, signal),
    upload: (file, onProgress) => {
        const form = new FormData();
        form.append('file', file);

        return api
            .post('/imports', form, {
                headers: { 'Content-Type': 'multipart/form-data' },
                onUploadProgress: (event) => {
                    if (onProgress && event.total) {
                        onProgress(Math.round((event.loaded / event.total) * 100));
                    }
                },
            })
            .then((response) => response.data);
    },
    importSample: () => postJson('/datasets/sample/import'),
    remove: (id) => api.delete(`/imports/${id}`).then((response) => response.data),
    errorReportUrl: (id) => `/imports/${id}/errors/export`,
};
