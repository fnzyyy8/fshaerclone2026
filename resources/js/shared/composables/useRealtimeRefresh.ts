import {echoIsConfigured, useEcho} from '@laravel/echo-vue'
import {onBeforeUnmount} from "vue";

// Runs `onChange` when `event` arrives on the private `channel` (Laravel Reverb).
// A burst of events, e.g. an Excel import saving hundreds of rows, is collapsed
// into a single call once `delayMs` passes without a new one.
// Does nothing when Echo is not configured (no VITE_REVERB_APP_KEY in the build).
//
// Usage:
//   useRealtimeRefresh('customers', '.customers.changed', reloadList);
export function useRealtimeRefresh(channel: string, event: string, onChange: () => void, delayMs = 1000): void {
    if (!echoIsConfigured()) return;

    let timer: number | undefined

    useEcho(channel, event, () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(onChange, delayMs);
    });
    onBeforeUnmount(() => window.clearTimeout(timer))
}
