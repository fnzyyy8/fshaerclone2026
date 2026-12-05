import type { OfficerTask, TaskListResponse } from '@/domains/tasks/types/task';
import { api } from '@/shared/utils/api';

// JSON endpoints of UserTaskController.

export function signTasks(ids: number[]) {
    return api<TaskListResponse>({ method: 'post', url: '/tugas-anda/sign', data: { items: ids } });
}

export function revokeTask(task: OfficerTask) {
    return api<TaskListResponse>({
        method: 'delete',
        url: `/tugas-anda/${encodeURIComponent(task.reff_id_pelanggan)}/${encodeURIComponent(task.ba_type)}`,
    });
}
