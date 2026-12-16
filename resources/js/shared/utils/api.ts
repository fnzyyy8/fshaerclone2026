import type { AxiosRequestConfig } from 'axios';

// Calls one of the app's JSON endpoints ({ success, message, ... }) through
// window.axios (which adds the CSRF header). Never throws: a failed request
// resolves with success: false and the server's message when it sent one.

export type ApiResult<T = Record<string, unknown>> = T & { success: boolean; message?: string };

export async function api<T = Record<string, unknown>>(config: AxiosRequestConfig, fallback = 'Terjadi kesalahan jaringan.'): Promise<ApiResult<T>> {
    try {
        const { data } = await window.axios.request<ApiResult<T>>(config);
        return data;
    } catch (error) {
        const data = (error as { response?: { data?: Partial<ApiResult<T>> & { errors?: unknown } } }).response?.data;
        // A validation answer (errors, no message) is not a network failure: say so, the callers list the errors.
        const message = data?.message ?? (data?.errors ? 'Periksa kembali isian:' : fallback);
        return { ...(data ?? {}), success: false, message } as ApiResult<T>;
    }
}
