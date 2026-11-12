import axios from 'axios';
import { toast } from '@/composables/useToast';
import { t } from '@/i18n';

/** Shared axios instance: session cookie auth + XSRF, JSON envelope from /api/v1. */
export const http = axios.create({
    baseURL: '/api/v1',
    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
    withCredentials: true,
    xsrfCookieName: 'XSRF-TOKEN',
    xsrfHeaderName: 'X-XSRF-TOKEN',
});

/** Extract a human readable message from an axios error. */
export function errorMessage(error) {
    const data = error?.response?.data;
    if (data?.errors) {
        const first = Object.values(data.errors)[0];
        if (Array.isArray(first) && first.length) return first[0];
    }
    if (data?.message) return data.message;
    if (error?.response?.status === 403) return t('You do not have permission to perform this action.');
    if (error?.response?.status === 419) return t('Your session expired. Reload the page.');
    if (error?.code === 'ECONNABORTED') return t('The request timed out.');
    return error?.message || t('Unexpected error');
}

export function setupHttp() {
    http.interceptors.response.use(
        (response) => response,
        (error) => {
            if (error?.response?.status === 401) {
                window.location.href = '/login';
            }
            return Promise.reject(error);
        },
    );
}

/**
 * Run an API call with standard toast handling.
 * @returns {Promise<any|null>} response data or null on error
 */
export async function apiCall(fn, { success, errorTitle } = {}) {
    try {
        const { data } = await fn(http);
        if (success) toast.success(typeof success === 'function' ? success(data) : success, data?.message);
        return data ?? {};
    } catch (e) {
        toast.error(errorTitle ?? t('Action failed'), errorMessage(e));
        return null;
    }
}
