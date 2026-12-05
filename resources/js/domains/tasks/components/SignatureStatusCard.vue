<script setup lang="ts">
// Small card showing whether the user has a signature set up in My Profile.

defineProps<{ hasSignature: boolean; signatureUrl: string | null }>();

const profileUrl = '/me#signature-section';
</script>

<template>
    <div class="flex shrink-0 items-center gap-3 rounded-xl border p-3" :class="hasSignature ? 'border-emerald-200 bg-emerald-50/50' : 'border-amber-200 bg-amber-50'">
        <template v-if="hasSignature && signatureUrl">
            <div class="flex h-12 w-24 items-center justify-center overflow-hidden rounded-lg border border-gray-200 bg-white p-1">
                <img :src="signatureUrl" alt="Tanda Tangan Anda" class="max-h-10 max-w-full object-contain" />
            </div>
            <div class="text-xs">
                <div class="flex items-center gap-1 font-semibold text-emerald-800"><i class="fas fa-check-circle"></i> Tanda Tangan Siap</div>
                <a :href="profileUrl" class="mt-0.5 inline-block font-medium text-aergas-navy hover:underline">Ubah di My Profile</a>
            </div>
        </template>
        <template v-else-if="!hasSignature">
            <i class="fas fa-exclamation-triangle text-lg text-amber-600"></i>
            <div class="text-xs">
                <div class="font-semibold text-amber-900">Tanda tangan belum diatur</div>
                <a :href="profileUrl" class="mt-1 inline-flex items-center gap-1 rounded-lg bg-aergas-navy px-2.5 py-1 font-semibold text-white hover:bg-aergas-navy-dark">
                    <i class="fas fa-pen-nib"></i> Atur di My Profile
                </a>
            </div>
        </template>
    </div>
</template>
