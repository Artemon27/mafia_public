<?php

namespace App\Events;

use App\Enums\Role;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class KomissarCheck implements ShouldBroadcastNow, shouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $gameId;
    public $revision;
    public $userId;
    public $targetId;
    public $targetRole;
    /**
     * Create a new event instance.
     */
    public function __construct(int $gameId, int $revision, int $userId, int $targetId, Role $targetRole)
    {
        $this->gameId = $gameId;
        $this->revision = $revision;
        $this->userId = $userId;
        $this->targetId = $targetId;
        $this->targetRole = $targetRole;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('user.' . $this->userId . '.game.' . $this->gameId)
        ];
    }

    public function broadcastAs(): string
    {
        return 'game.komissar.check';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array
     */
    public function broadcastWith(): array
    {
        $data = [
            'target_id' => $this->targetId,
            'target_role' => $this->targetRole,
            'timestamp' => now()->toISOString(),
            'revision' => $this->revision,
        ];

        return $data;
    }
}
