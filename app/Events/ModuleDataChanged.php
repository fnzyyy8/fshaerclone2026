<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An SK / SR / Gas In record was created, updated or deleted: open lists reload.
 *
 * Only a signal, never the data itself: the listener reloads through the API, so the
 * project scope still decides what each account may see.
 */
class ModuleDataChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** Module name as in getModuleName() => channel name. */
    public const CHANNELS = [
        'sk' => 'sk-data',
        'sr' => 'sr-data',
        'gas_in' => 'gas-in-data',
    ];

    public function __construct(
        public string $module,
        public string $reffId,
        public string $action,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(self::CHANNELS[$this->module]),
        ];
    }

    public function broadcastAs(): string
    {
        return 'module.changed';
    }
}
