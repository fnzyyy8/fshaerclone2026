import type { IntegrationResult, SystemStats } from '@/domains/admin/types/settings';
import { api } from '@/shared/utils/api';

// JSON endpoints behind the System Settings page.

export function fetchSystemStats() {
    return api<{ data?: SystemStats }>({ url: '/admin/api/system-stats' }, 'Failed to load system stats');
}

export function testIntegrations() {
    return api<{ results?: Record<string, IntegrationResult>; overall_status?: string }>({ url: '/admin/api/test-integrations' }, 'Failed to test integrations');
}
