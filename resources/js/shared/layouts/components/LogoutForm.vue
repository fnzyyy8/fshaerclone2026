<script setup lang="ts">
// POST /logout as a normal form (not an Inertia visit): logout redirects to
// the Blade login page, which Inertia cannot render. The slot is the button.

const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
</script>

<template>
    <form method="POST" action="/logout">
        <input type="hidden" name="_token" :value="csrfToken" />
        <slot />
    </form>
</template>
