// Props of /admin/sync-sheets (SystemToSheetSyncController@index).

export interface SheetSyncSettings {
    spreadsheet_id: string;
    sheet_name: string;
    start_row: number;
    sync_mode: 'interval' | 'daily';
    sync_time: string;
    sync_interval_minutes: number;
    auto_sync_enabled: boolean;
}
