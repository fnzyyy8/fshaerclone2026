// Input modules (SK, SR, Gas In): props of modules/RecordCreate.vue and
// modules/RecordEdit.vue (ModuleFormService), and the isometric editor data.

import type { StoredPhoto } from '@/shared/components/photo/ExistingPhoto.vue';

export interface FormModule {
    /** InputModuleRegistry key: sk, sr, gas_in. */
    key: string;
    label: string;
    date_label: string;
    /** Date column sent to store / update, e.g. tanggal_instalasi. */
    date_field: string;
    /** List URL; a record is `${index_url}/${id}`. */
    index_url: string;
    store_url: string;
    /** customers.validate-reff with "__REFF__" in place of the reff id. */
    validate_reff_url: string;
}

/** One material number input (InputModuleRegistry FORMS). */
export interface MaterialField {
    field: string;
    label: string;
    unit: 'meter' | 'pcs';
    required: boolean;
    /** 0 is not enough either (SK pipe length). */
    positive?: boolean;
    min?: number;
    max: number;
    hint?: string;
    /** Takes a whole row. */
    wide?: boolean;
}

/** Material values while editing: what the inputs hold ('' when empty). */
export type MaterialValues = Record<string, string | number>;

export interface PhotoSlot {
    field: string;
    label: string;
    accept: string[];
}

export interface EditPhotoSlot extends PhotoSlot {
    photo: StoredPhoto | null;
}

export interface EditLock {
    locked: boolean;
    message: string | null;
}

export interface ReffCustomer {
    reff_id_pelanggan: string;
    nama_pelanggan: string | null;
    alamat: string | null;
    no_telepon: string | null;
    kelurahan: string | null;
    padukuhan: string | null;
    status: string | null;
}

export interface EditRecord {
    id: number;
    reff_id_pelanggan: string;
    status: string;
    /** YYYY-MM-DD, '' when empty. */
    date: string;
    created_by: number | null;
    /** Materials and the module's other fields (InputModuleRegistry FORMS fields). */
    values: Record<string, string | number | null>;
}

export interface UserOption {
    id: number;
    name: string;
}

// ---- Isometric editor -------------------------------------------------------

export type IsoDirection = 'E' | 'W' | 'N' | 'S' | 'UP' | 'DOWN' | 'NE' | 'NW' | 'SE' | 'SW';

export interface BalloonOffset {
    dx: number;
    dy: number;
}

export interface IsoFitting {
    field: string;
    short: string;
    qty: number;
}

export interface IsoNode {
    id: number;
    /** World position (x = East, y = South, z = Up). */
    x: number;
    y: number;
    z: number;
    /** Screen position (30° isometric projection). */
    sx: number;
    sy: number;
    fittings: IsoFitting[];
    /** Dragged fitting balloons, by BOM item number. */
    balloon_offs?: Record<string, BalloonOffset>;
}

export interface IsoSegment {
    id: number;
    from: number;
    to: number;
    dir: IsoDirection;
    length_m: number;
    pipe_field: string;
    /** Signed distance (px) of the dimension line from the pipe. */
    dim_off?: number;
    balloon_off?: BalloonOffset;
    /** Dragged joint balloons, by metre mark. */
    joint_offs?: Record<string, BalloonOffset>;
}

export interface IsoMaterialSpec {
    label?: string;
    size?: string;
    spec?: string;
    schedule?: string;
    unit?: string;
}

export interface IsoSpecs {
    design_code?: string;
    materials?: Record<string, IsoMaterialSpec>;
    [key: string]: unknown;
}

export interface IsoDrawing {
    nodes: IsoNode[];
    segments: IsoSegment[];
    north_angle: number;
    notes: string;
    revision: string;
    drawing_number: string;
    line_number: string;
    spool_number: string;
}

export interface IsometricSettings {
    specs: IsoSpecs;
    drawing: IsoDrawing | null;
    locked: boolean;
    lock_reason: string;
}

export interface BomItem {
    no: number;
    field: string;
    label: string;
    size: string;
    spec: string;
    schedule: string;
    qty: number;
    unit: string;
}
