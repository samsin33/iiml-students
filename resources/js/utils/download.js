import { api, cleanParams, normalizeError } from '../services/api';

function filenameFrom(disposition, fallback) {
    const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition || '');

    return match ? decodeURIComponent(match[1]) : fallback;
}

/**
 * Download a file from the API as a blob, surfacing JSON error messages when the request fails.
 */
export async function downloadFile(url, params = {}, fallbackName = 'download') {
    try {
        const response = await api.get(url, { params: cleanParams(params), responseType: 'blob' });
        const name = filenameFrom(response.headers['content-disposition'], fallbackName);
        const objectUrl = URL.createObjectURL(response.data);
        const link = document.createElement('a');
        link.href = objectUrl;
        link.download = name;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);

        return name;
    } catch (error) {
        throw normalizeError(error);
    }
}
