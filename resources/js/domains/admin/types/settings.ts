// Props and API data of /admin/settings (AdminController@settings).

export interface IntegrationResult {
    status?: string;
    message?: string;
}

/** Loose shape of /admin/api/system-stats; every part may be missing. */
export interface SystemStats {
    users?: { total?: number; active?: number };
    customers?: { total?: number };
    photos?: { total?: number; approval_rate?: number };
    modules?: Record<'sk' | 'sr' | 'gas_in', { total?: number; completed?: number } | undefined>;
    storage?: { total_files?: number; total_size_human?: string; recent_uploads?: number; by_module?: Record<string, { count: number; size_human: string }> };
    performance?: { daily_completions?: number; avg_processing_time?: number; sla_compliance?: { compliance_rate?: number } };
    recent_activities?: { id: number; description: string; user: string; created_at_human: string }[];
}
