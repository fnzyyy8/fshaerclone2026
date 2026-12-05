import type { CustomerListItem, ModuleSummary } from '@/domains/customers/types/customer';

// WhatsApp text for the "Salin Pesan WA" action of customer inputers
// (was resources/views/customers/partials/whatsapp-copy-script.blade.php).

export type WhatsappCustomer = Pick<
    CustomerListItem,
    | 'nama_pelanggan' | 'reff_id_pelanggan' | 'alamat' | 'latitude' | 'longitude' | 'rt' | 'rw' | 'no_telepon'
    | 'padukuhan' | 'kelurahan' | 'kecamatan' | 'kota_kabupaten' | 'status' | 'validated_at' | 'tanggal_registrasi'
    | 'created_at' | 'keterangan' | 'validation_notes' | 'sk_data' | 'sr_data' | 'gas_in_data'
>;

function date(value: string | null | undefined): string {
    if (!value) return '-';
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return String(value);
    return `${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}/${d.getFullYear()}`;
}

function phone(value: string | null | undefined): string {
    const digits = String(value ?? '').replace(/[^0-9]/g, '');
    if (!digits) return '-';
    return digits.startsWith('0') ? `62${digits.slice(1)}` : digits;
}

function moduleState(module: ModuleSummary | null): string {
    if (!module) return 'BELUM';
    return module.module_status === 'completed' ? 'SUDAH' : 'PROSES';
}

function validation(status: string | null): string {
    switch (String(status ?? '').toLowerCase()) {
        case 'lanjut':
        case 'in_progress':
        case 'validated':
            return '🟢 *LANJUT PEMASANGAN*';
        case 'menunda':
            return '🟡 *MENUNDA*';
        case 'batal':
            return '🔴 *BATAL*';
        default:
            return '🟡 *MENUNGGU VALIDASI*';
    }
}

function coordinate(value: number | string): string {
    const n = Number(value);
    return Number.isFinite(n) ? n.toFixed(6) : String(value).trim();
}

export function buildWhatsappMessage(c: WhatsappCustomer): string {
    const divider = '━━━━━━━━━━━━━━━━━━━━━━';
    const hasCoords = c.latitude !== null && c.latitude !== '' && c.longitude !== null && c.longitude !== '';
    const maps = hasCoords
        ? `👉 *Lihat Maps*\nhttps://www.google.com/maps/search/?api=1&query=${encodeURIComponent(coordinate(c.latitude!))}%2C%20${encodeURIComponent(coordinate(c.longitude!))}`
        : '👉 *Lihat Maps:* -';
    const area = [c.padukuhan, c.kelurahan, c.kecamatan, c.kota_kabupaten]
        .map((v) => (v ? String(v).trim() : ''))
        .filter((v, i, all) => v && all.indexOf(v) === i)
        .join(', ');
    const notes = (c.keterangan || c.validation_notes || '').trim();
    const schedule = c.sk_data?.tanggal_instalasi || c.sr_data?.tanggal_pemasangan || c.gas_in_data?.tanggal_gas_in || null;

    return [
        '📍 *DATA VALIDASI CAPEL*',
        divider,
        `👤 *Nama:* ${c.nama_pelanggan || '-'}`,
        `🆔 *No. Reff:* ${c.reff_id_pelanggan || '-'}`,
        `📍 *Alamat:* ${c.alamat || '-'}`,
        maps,
        `🏘️ *RT/RW:* ${c.rt ? String(c.rt).trim() : '-'} / ${c.rw ? String(c.rw).trim() : '-'}`,
        `📱 *No. HP:* ${phone(c.no_telepon)}`,
        `📌 *Area:* ${area || '-'}`,
        '',
        divider,
        '📊 *STATUS PELANGGAN*',
        `🔹 SK: ${moduleState(c.sk_data)} | SR: ${moduleState(c.sr_data)} | Konversi: ${moduleState(c.gas_in_data)}`,
        '',
        divider,
        '📋 *HASIL VALIDASI*',
        validation(c.status),
        `📅 *Kunjungan:* ${date(c.validated_at || c.tanggal_registrasi || c.created_at)}`,
        `📝 *Keterangan:*${notes ? ` ${notes}` : ''}`,
        '',
        divider,
        '🔧 *PEMASANGAN*',
        `📅 *Jadwal:* ${date(schedule)}`,
    ].join('\n');
}

/** Copies text; falls back to a hidden textarea on non-HTTPS pages. */
export async function copyText(text: string): Promise<void> {
    if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(text);
        return;
    }
    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.setAttribute('readonly', '');
    textarea.style.position = 'fixed';
    textarea.style.top = '-9999px';
    document.body.appendChild(textarea);
    textarea.select();
    const ok = document.execCommand('copy');
    textarea.remove();
    if (!ok) throw new Error('copy failed');
}
