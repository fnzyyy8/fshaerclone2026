<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import type { CustomerListItem, CustomerPermissions } from '@/domains/customers/types/customer';
import { moduleUrl } from '@/domains/customers/utils/customer-format';

// "⋮" menu of a customer row. Rendered in <body> at the button's position so the
// table's overflow does not clip it; opens upwards near the bottom of the screen.

const props = defineProps<{ customer: CustomerListItem; can: CustomerPermissions }>();
const emit = defineEmits<{ validate: []; delete: []; copyWhatsapp: [] }>();

const open = ref(false);
const position = ref({ top: 0, left: 0 });
const menu = ref<HTMLElement | null>(null);

function toggle(event: MouseEvent): void {
    if (open.value) {
        open.value = false;
        return;
    }
    const rect = (event.currentTarget as HTMLElement).getBoundingClientRect();
    const width = 192;
    const height = 260;
    const pad = 8;
    const left = Math.min(Math.max(rect.right - width, pad), window.innerWidth - width - pad);
    const below = window.innerHeight - rect.bottom;
    const top = below < height && rect.top > height ? rect.top - height - 6 : rect.bottom + 6;
    position.value = { top: Math.max(top, pad), left };
    open.value = true;
}

function close(): void {
    open.value = false;
}

function onOutside(event: MouseEvent): void {
    if (menu.value && !menu.value.contains(event.target as Node)) close();
}

function onKey(event: KeyboardEvent): void {
    if (event.key === 'Escape') close();
}

function listen(on: boolean): void {
    if (on) {
        document.addEventListener('click', onOutside);
        window.addEventListener('keydown', onKey);
        window.addEventListener('scroll', close, true);
        window.addEventListener('resize', close);
    } else {
        document.removeEventListener('click', onOutside);
        window.removeEventListener('keydown', onKey);
        window.removeEventListener('scroll', close, true);
        window.removeEventListener('resize', close);
    }
}

watch(open, (isOpen) => listen(isOpen));
onBeforeUnmount(() => listen(false));

function run(action: 'validate' | 'delete' | 'copyWhatsapp'): void {
    close();
    if (action === 'validate') emit('validate');
    else if (action === 'delete') emit('delete');
    else emit('copyWhatsapp');
}

const item = 'flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-100';
const c = props.customer;
</script>

<template>
    <button type="button" class="rounded-sm p-1.5 text-gray-500 hover:bg-gray-100 hover:text-gray-700" aria-label="Menu Aksi" @click.stop="toggle">
        <i class="fas fa-ellipsis-v"></i>
    </button>
    <Teleport to="body">
        <div
            v-if="open"
            ref="menu"
            class="fixed z-50 w-48 overflow-hidden rounded-lg border border-gray-200 bg-white py-1 shadow-lg"
            :style="{ top: `${position.top}px`, left: `${position.left}px` }"
        >
            <template v-if="can.copyWhatsapp">
                <button type="button" :class="item" @click="run('copyWhatsapp')"><i class="fab fa-whatsapp w-4 text-green-600"></i>Salin Pesan WA</button>
                <div class="my-1 border-t border-gray-100"></div>
            </template>
            <a :href="moduleUrl('sk', c.sk_data, c.reff_id_pelanggan)" :class="item"><i class="fas fa-fire w-4 text-green-600"></i>{{ c.sk_data ? 'Edit SK' : 'Buat SK' }}</a>
            <a :href="moduleUrl('sr', c.sr_data, c.reff_id_pelanggan)" :class="item"><i class="fas fa-route w-4 text-yellow-600"></i>{{ c.sr_data ? 'Edit SR' : 'Buat SR' }}</a>
            <a :href="moduleUrl('gas-in', c.gas_in_data, c.reff_id_pelanggan)" :class="item"><i class="fas fa-gas-pump w-4 text-orange-600"></i>{{ c.gas_in_data ? 'Edit Gas In' : 'Buat Gas In' }}</a>
            <a :href="`/customers/${c.reff_id_pelanggan}`" :class="item"><i class="fas fa-eye w-4 text-blue-600"></i>Detail</a>
            <button v-if="c.status === 'pending'" type="button" :class="item" @click="run('validate')"><i class="fas fa-check w-4 text-green-600"></i>Validate</button>
            <template v-if="can.delete">
                <div class="my-1 border-t border-gray-100"></div>
                <button type="button" :class="[item, 'text-red-600 hover:bg-red-50']" @click="run('delete')"><i class="fas fa-trash w-4"></i>Hapus</button>
            </template>
        </div>
    </Teleport>
</template>
