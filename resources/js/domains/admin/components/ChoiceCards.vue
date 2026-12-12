<script setup lang="ts" generic="T extends string | boolean">
// Selectable cards in place of a long radio list: icon, title and a short explanation.
// The chosen card gets the primary border and a check mark. Keyboard: Tab to a card,
// Space or Enter to choose it (each card is a real radio input).

export interface ChoiceOption<V> {
    value: V;
    title: string;
    text: string;
    icon: string;
}

withDefaults(defineProps<{ options: ChoiceOption<T>[]; name: string; columns?: 1 | 2 | 3 }>(), { columns: 2 });
const model = defineModel<T>({ required: true });
</script>

<template>
    <div class="grid gap-2" :class="{ 'sm:grid-cols-2': columns === 2, 'sm:grid-cols-3': columns === 3 }" role="radiogroup">
        <label
            v-for="option in options"
            :key="String(option.value)"
            class="relative flex cursor-pointer gap-3 rounded-lg border p-3 transition-colors focus-within:ring-2 focus-within:ring-primary/40"
            :class="model === option.value ? 'border-primary bg-primary/5' : 'border-gray-200 hover:border-gray-300 hover:bg-gray-50'"
            :data-choice="String(option.value)"
        >
            <input v-model="model" type="radio" :name="name" :value="option.value" class="sr-only" />
            <v-icon :icon="option.icon" size="20" :color="model === option.value ? 'primary' : 'grey'" class="mt-0.5 shrink-0" />
            <span class="min-w-0 text-sm">
                <span class="block font-medium text-gray-900">{{ option.title }}</span>
                <span class="block text-xs leading-snug text-gray-500">{{ option.text }}</span>
            </span>
        </label>
    </div>
</template>
