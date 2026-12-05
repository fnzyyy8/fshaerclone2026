import { onBeforeUnmount, ref, watch } from 'vue';

// Open/close state for a dropdown that closes on an outside click or Esc,
// like Alpine's x-data="{ open: false }" + @click.outside on the Blade pages.
// Put `ref="root"` on the element that wraps the button and the menu.

export function useDropdown() {
    const open = ref(false);
    const root = ref<HTMLElement | null>(null);

    function onDocumentClick(event: MouseEvent): void {
        if (root.value && !root.value.contains(event.target as Node)) {
            open.value = false;
        }
    }

    function onKeydown(event: KeyboardEvent): void {
        if (event.key === 'Escape') {
            open.value = false;
        }
    }

    function stopListening(): void {
        document.removeEventListener('click', onDocumentClick);
        window.removeEventListener('keydown', onKeydown);
    }

    watch(open, (isOpen) => {
        if (isOpen) {
            document.addEventListener('click', onDocumentClick);
            window.addEventListener('keydown', onKeydown);
        } else {
            stopListening();
        }
    });

    onBeforeUnmount(stopListening);

    return {
        open,
        root,
        toggle: () => (open.value = !open.value),
        close: () => (open.value = false),
    };
}
