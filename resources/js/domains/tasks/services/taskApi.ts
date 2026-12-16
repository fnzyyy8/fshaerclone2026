import type { OfficerTask, TaskListResponse } from '@/domains/tasks/types/task';
import { api } from '@/shared/utils/api';

// JSON endpoints of UserTaskController.

/** officerId: the officer a super admin chose; null signs with each module's officer. */
export function signTasks(ids: number[], officerId: number | null = null) {
    return api<TaskListResponse>({ method: 'post', url: '/tugas-anda/sign', data: { items: ids, officer_id: officerId } });
}

export function revokeTask(task: OfficerTask) {
    return api<TaskListResponse>({
        method: 'delete',
        url: `/tugas-anda/${encodeURIComponent(task.reff_id_pelanggan)}/${encodeURIComponent(task.ba_type)}`,
    });
}
