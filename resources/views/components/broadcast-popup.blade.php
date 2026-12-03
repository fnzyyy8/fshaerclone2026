{{--
    Broadcast popup shown when a signed-in user opens the app.
    Broadcasts queue up oldest first; closing one records the view and shows the next.
--}}
@php
    $pendingBroadcasts = auth()->check()
        ? app(\App\Services\BroadcastService::class)->pendingFor(auth()->user())
            ->map(fn ($b) => [
                'id' => $b->id,
                'title' => $b->title,
                'message' => $b->message,
                'image' => $b->image_path ? route('broadcasts.image', $b) : null,
                'seenUrl' => route('broadcasts.seen', $b),
            ])->values()
        : collect();
@endphp

@if ($pendingBroadcasts->isNotEmpty())
    <div x-data="broadcastPopup(@js($pendingBroadcasts))" x-show="current" x-cloak
         class="fixed inset-0 z-[70] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Pengumuman"
         @keydown.escape.window="close()">
        <div class="absolute inset-0 bg-gray-900/60" @click="close()"></div>

        <template x-if="current">
            <x-broadcast.panel item="current" counter="queue.length > 1 ? (index + 1) + ' / ' + queue.length : ''" data-broadcast-popup>
                <button type="button" @click="close()"
                        class="px-5 py-2 text-sm font-medium text-white bg-aergas-orange rounded-lg hover:opacity-90"
                        x-text="index + 1 < queue.length ? 'Berikutnya' : 'Tutup'"></button>
            </x-broadcast.panel>
        </template>
    </div>

    <script>
        function broadcastPopup(queue) {
            return {
                queue,
                index: 0,
                get current() {
                    return this.queue[this.index] || null;
                },
                close() {
                    const item = this.current;
                    if (!item) return;

                    fetch(item.seenUrl, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                        },
                        keepalive: true,
                    }).catch(() => {});

                    this.index++;
                },
            };
        }
    </script>
@endif
