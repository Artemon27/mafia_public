<?php

namespace App\Events;

use App\Models\GameAction;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class GameNightActionEvent implements ShouldBroadcastNow, shouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $gameId;
    public $revision;
    public $action;
    public $userId;
    /**
     * Create a new event instance.
     */
    public function __construct(int $gameId, int $revision, int $userId, GameAction $action)
    {
        $this->gameId = $gameId;
        $this->revision = $revision;
        $this->action = $action;
        $this->userId = $userId;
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
        return 'game.night.action';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array
     */
    public function broadcastWith(): array
    {
        $data = [
            'id' => $this->action->id,
            'player_id' => $this->action->player_id,
            'target_id' => $this->action->target_id,
            'phase' => $this->action->phase,
            'round' => $this->action->round,
            'action_type' => $this->action->action_type,
            'timestamp' => now()->toISOString(),
            'revision' => $this->revision,
        ];

        return $data;
    }
}
