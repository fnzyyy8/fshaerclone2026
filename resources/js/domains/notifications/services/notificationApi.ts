// Calls to the existing JSON endpoints of NotificationController.
// axios (window.axios from bootstrap.ts) sends the XSRF token automatically.

interface ApiResult {
    success: boolean;
    message: string;
}

async function send(method: 'post' | 'delete', url: string): Promise<ApiResult> {
    const response = await window.axios.request<ApiResult>({
        method,
        url,
        headers: { Accept: 'application/json' },
    });
    return response.data;
}

export const notificationApi = {
    markAsRead: (id: number) => send('post', `/notifications/${id}/read`),
    markAllAsRead: () => send('post', '/notifications/read-all'),
    remove: (id: number) => send('delete', `/notifications/${id}`),
};
