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
    <v-alert v-if="messages.length > 0" type="error" variant="tonal" density="compact" :title="title" class="text-sm">
        <ul class="list-inside list-disc space-y-0.5">
            <li v-for="message in messages" :key="message">{{ message }}</li>
        </ul>
    </v-alert>
</template>
