// Shapes of the JSON sent by App\Http\Controllers\Web\DashboardController (only the parts the page uses).

export interface DashboardFilters {
    project_id: string;
    kecamatan: string;
    kelurahan: string;
    padukuhan: string;
    from: string;
    to: string;
}

/** Labels + values in a fixed server order, e.g. donut_stats.photo_approval. */
export interface ChartSet {
    labels: string[];
    data: number[];
}

export interface ModuleCounts {
    total: number;
    draft: number;
    ready: number;
    completed: number;
    in_progress: number;
    rejected: number;
}

export interface MapCustomer {
    id: string;
    reff_id: string;
    title: string | null;
    kelurahan: string | null;
    padukuhan: string | null;
    lat: number;
    lng: number;
    status: string | null;
    progress: string | null;
}

export interface DashboardData {
    totals: {
        total_customers: number;
        in_progress: number;
        done: number;
        batal: number;
        pending_validasi: number;
        completion_rate: number;
    };
    modules: {
        sk: ModuleCounts;
        sr: ModuleCounts;
        gas_in: ModuleCounts;
        pie_charts: {
            completion_status: ChartSet;
            progress_distribution: ChartSet;
        };
    };
    donut_stats: {
        photo_approval: ChartSet;
        customer_types: ChartSet;
    };
    photos: {
        total_photos: number;
        pending_tracer: number;
        pending_cgp: number;
        approved: number;
        approval_rate: number;
    };
    performance: {
        monthly_completion_rate: number | null;
        avg_completion_days: number | null;
        sla_compliance: {
            tracer_violations: number;
            cgp_violations: number;
            compliance_percentage: number;
        };
    };
    pipe_stats: {
        average_length: number;
        total_length: number;
        total_sk: number;
        exceed_threshold: number;
        threshold: number;
    };
    // Sent because the page asks with include_coordinates=1.
    customers: MapCustomer[];
    maps_stats: {
        customers_with_coordinates: number;
        customers_without_coordinates: number;
        coordinate_coverage_rate: number;
    };
    filter_options: {
        kecamatan: string[];
        kelurahan: string[];
        padukuhan: string[];
    };
    updated_at: string;
}

export type TrendPeriod = 'daily' | 'weekly' | 'monthly';
export type TrendModule = 'all' | 'sk' | 'sr' | 'gas_in';

export interface InstallationTrend {
    labels: string[];
    datasets: { label: string; data: number[]; type: 'bar' | 'line' }[];
}

export interface MarkerDetail {
    reff_id: string;
    title: string | null;
    alamat: string | null;
    kelurahan: string | null;
    padukuhan: string | null;
    status: string | null;
    progress_status: string | null;
    jenis_pelanggan: string | null;
    tanggal_registrasi: string | null;
    progress_percentage: number;
    keterangan: string | null;
    coordinates: { lat: number; lng: number };
}

export interface PipeExceedRow {
    id: number;
    reff_id: string;
    nama_pelanggan: string;
    alamat: string;
    kelurahan: string;
    panjang_pipa: number;
    excess_length: number;
    tanggal_instalasi: string;
    status: string;
}
