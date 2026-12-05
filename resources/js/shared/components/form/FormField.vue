<script setup lang="ts">
// Label + control + error message. The control goes in the default slot:
//   <FormField label="Nama" required :error="form.errors.name"><TextInput v-model="form.name" /></FormField>

withDefaults(
    defineProps<{
        label?: string;
        required?: boolean;
        error?: string;
        hint?: string;
        /** "sm" = small grey labels used inside repeated rows. */
        size?: 'sm' | 'md';
    }>(),
    { label: undefined, required: false, error: undefined, hint: undefined, size: 'md' },
);
</script>

<template>
    <label class="block">
        <span
            v-if="label"
            class="block font-medium"
            :class="size === 'sm' ? 'mb-1 text-xs text-gray-600' : 'mb-1.5 text-sm text-gray-700'"
        >
            {{ label }} <span v-if="required" class="text-red-500">*</span>
        </span>
        <slot />
        <span v-if="hint && !error" class="mt-1 block text-xs text-gray-500">{{ hint }}</span>
        <span v-if="error" class="mt-1 block text-xs text-red-600">{{ error }}</span>
    </label>
</template>
