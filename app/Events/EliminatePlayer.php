<?php

namespace App\Events;

use App\Enums\Role;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class EliminatePlayer implements ShouldBroadcastNow, shouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $gameId;
    public $revision;
    public $playerId;
    public $playerRole;
    /**
     * Create a new event instance.
     */
    public function __construct(int $gameId, int $revision, int $playerId, Role $playerRole)
    {
        $this->gameId = $gameId;
        $this->revision = $revision;
        $this->playerId = $playerId;
        $this->playerRole = $playerRole;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('game.' . $this->gameId)
        ];
    }

    public function broadcastAs(): string
    {
        return 'game.eliminate.player';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array
     */
    public function broadcastWith(): array
    {
        $data = [
            'game_id' => $this->gameId,
            'player_id' => $this->playerId,
            'player_role' => $this->playerRole,
            'timestamp' => now()->toISOString(),
            'revision' => $this->revision,
        ];

        return $data;
    }
}
