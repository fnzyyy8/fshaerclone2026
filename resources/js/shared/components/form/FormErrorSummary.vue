<script setup lang="ts">
import { computed } from 'vue';

// "Periksa kembali isian form" box listing every validation error, like the
// $errors->all() block of the Blade forms. Pass form.errors from useForm.

const props = withDefaults(defineProps<{ errors: Record<string, string | undefined>; title?: string }>(), {
    title: 'Periksa kembali isian form:',
});

const messages = computed(() => [...new Set(Object.values(props.errors).filter((m): m is string => !!m))]);
</script>

<template>
    <div v-if="messages.length > 0" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
        <div class="mb-1 font-semibold"><i class="fas fa-exclamation-triangle mr-1"></i> {{ title }}</div>
        <ul class="list-inside list-disc space-y-0.5">
            <li v-for="message in messages" :key="message">{{ message }}</li>
        </ul>
    </div>
</template>
