@if(auth()->user()->hasRole('customer_inputer'))
<script>
(function () {
    function formatWaDate(value) {
        if (!value) return '-';
        const d = new Date(value);
        if (Number.isNaN(d.getTime())) return String(value);
        const dd = String(d.getDate()).padStart(2, '0');
        const mm = String(d.getMonth() + 1).padStart(2, '0');
        const yyyy = d.getFullYear();
        return `${dd}/${mm}/${yyyy}`;
    }

    function formatWaPhone(phone) {
        if (!phone) return '-';
        const digits = String(phone).replace(/[^0-9]/g, '');
        if (!digits) return '-';
        if (digits.startsWith('0')) return '62' + digits.slice(1);
        return digits;
    }

    function formatModuleState(moduleObj) {
        if (!moduleObj) return 'BELUM';
        if (moduleObj.module_status === 'completed') return 'SUDAH';
        return 'PROSES';
    }

    function formatValidationResult(status) {
        switch (String(status || '').toLowerCase()) {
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

    window.buildCustomerWhatsappMessage = function (customer) {
        const divider = '━━━━━━━━━━━━━━━━━━━━━━';
        const nama = customer.nama_pelanggan || '-';
        const reff = customer.reff_id_pelanggan || '-';
        const alamat = customer.alamat || '-';

        const hasCoords = customer.latitude !== null && customer.latitude !== undefined && customer.latitude !== ''
            && customer.longitude !== null && customer.longitude !== undefined && customer.longitude !== '';

        let mapsLines;
        if (hasCoords) {
            const lat = Number(customer.latitude);
            const lng = Number(customer.longitude);
            const latStr = Number.isFinite(lat) ? lat.toFixed(6) : String(customer.latitude).trim();
            const lngStr = Number.isFinite(lng) ? lng.toFixed(6) : String(customer.longitude).trim();
            mapsLines = `👉 *Lihat Maps*\nhttps://www.google.com/maps/search/?api=1&query=${encodeURIComponent(latStr)}%2C%20${encodeURIComponent(lngStr)}`;
        } else {
            mapsLines = '👉 *Lihat Maps:* -';
        }

        const rt = customer.rt ? String(customer.rt).trim() : '-';
        const rw = customer.rw ? String(customer.rw).trim() : '-';
        const noHp = formatWaPhone(customer.no_telepon);

        const areaParts = [
            customer.padukuhan,
            customer.kelurahan,
            customer.kecamatan,
            customer.kota_kabupaten,
        ]
            .map(v => (v ? String(v).trim() : ''))
            .filter(Boolean)
            .filter((v, idx, arr) => arr.indexOf(v) === idx);
        const area = areaParts.length > 0 ? areaParts.join(', ') : '-';

        const skStatus = formatModuleState(customer.sk_data);
        const srStatus = formatModuleState(customer.sr_data);
        const konversiStatus = formatModuleState(customer.gas_in_data);

        const hasilValidasi = formatValidationResult(customer.status);
        const kunjungan = formatWaDate(customer.validated_at || customer.tanggal_registrasi || customer.created_at);
        const ketText = (customer.keterangan || customer.validation_notes || '').trim();

        const jadwalRaw = customer.sk_data?.tanggal_instalasi
            || customer.sr_data?.tanggal_pemasangan
            || customer.gas_in_data?.tanggal_gas_in
            || null;
        const jadwal = formatWaDate(jadwalRaw);

        return [
            '📍 *DATA VALIDASI CAPEL*',
            divider,
            `👤 *Nama:* ${nama}`,
            `🆔 *No. Reff:* ${reff}`,
            `📍 *Alamat:* ${alamat}`,
            mapsLines,
            `🏘️ *RT/RW:* ${rt} / ${rw}`,
            `📱 *No. HP:* ${noHp}`,
            `📌 *Area:* ${area}`,
            '',
            divider,
            '📊 *STATUS PELANGGAN*',
            `🔹 SK: ${skStatus} | SR: ${srStatus} | Konversi: ${konversiStatus}`,
            '',
            divider,
            '📋 *HASIL VALIDASI*',
            hasilValidasi,
            `📅 *Kunjungan:* ${kunjungan}`,
            `📝 *Keterangan:*${ketText ? ' ' + ketText : ''}`,
            '',
            divider,
            '🔧 *PEMASANGAN*',
            `📅 *Jadwal:* ${jadwal}`,
        ].join('\n');
    };

    window.copyCustomerWhatsappMessage = async function (customer) {
        const message = window.buildCustomerWhatsappMessage(customer);

        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(message);
            } else {
                const textarea = document.createElement('textarea');
                textarea.value = message;
                textarea.setAttribute('readonly', '');
                textarea.style.position = 'fixed';
                textarea.style.top = '-9999px';
                textarea.style.left = '-9999px';
                document.body.appendChild(textarea);
                textarea.focus();
                textarea.select();
                const ok = document.execCommand('copy');
                document.body.removeChild(textarea);
                if (!ok) {
                    throw new Error('execCommand copy failed');
                }
            }

            if (typeof window.showToast === 'function') {
                window.showToast('success', 'Pesan WhatsApp berhasil disalin! Tinggal paste di WhatsApp.');
            } else if (typeof window.showSuccessToast === 'function') {
                window.showSuccessToast('Pesan WhatsApp berhasil disalin! Tinggal paste di WhatsApp.');
            }
        } catch (err) {
            console.error('Copy WhatsApp message failed:', err);
            if (typeof window.showToast === 'function') {
                window.showToast('error', 'Gagal menyalin pesan WhatsApp.');
            } else if (typeof window.showErrorToast === 'function') {
                window.showErrorToast('Gagal menyalin pesan WhatsApp.');
            }
        }
    };
})();
</script>
@endif
