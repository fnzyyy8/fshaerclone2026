import type { AsmeSpecs, IntegrationResult, LocationDefaults, LocationLevel, LocationOptionGroups, ManagedLocationOption, SystemStats } from '@/domains/admin/types/settings';
import { api } from '@/shared/utils/api';

// JSON endpoints behind the System Settings page.

export function saveLocationDefaults(data: LocationDefaults) {
    return api<{ data?: LocationDefaults; options?: LocationOptionGroups }>({ method: 'post', url: '/admin/api/location-settings', data }, 'Gagal menyimpan pengaturan wilayah');
}

export function addLocationOption(type: LocationLevel, name: string, parentId: number | null) {
    return api<{ data?: LocationOptionGroups; option?: ManagedLocationOption }>(
        { method: 'post', url: '/admin/api/location-options', data: { type, name, parent_id: parentId } },
        'Gagal menambahkan opsi',
    );
}

export function deleteLocationOption(id: number) {
    return api<{ data?: LocationOptionGroups }>({ method: 'delete', url: `/admin/api/location-options/${id}` }, 'Gagal menghapus opsi');
}

export function saveAsmeSpecs(data: AsmeSpecs) {
    return api<{ data?: AsmeSpecs }>({ method: 'post', url: '/isometrics/settings/asme-specs', data }, 'Gagal menyimpan spesifikasi ASME B31.3');
}

export function fetchSystemStats() {
    return api<{ data?: SystemStats }>({ url: '/admin/api/system-stats' }, 'Failed to load system stats');
}

export function testIntegrations() {
    return api<{ results?: Record<string, IntegrationResult>; overall_status?: string }>({ url: '/admin/api/test-integrations' }, 'Failed to test integrations');
}
