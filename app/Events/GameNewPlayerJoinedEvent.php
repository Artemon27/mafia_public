<?php

namespace App\Events;

use App\Models\GamePlayer;
use App\Http\Resources\GamePlayerResource;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class GameNewPlayerJoinedEvent implements ShouldBroadcastNow, shouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $gameId;
    public $revision;
    public $player;
    public $positionsTable;
    /**
     * Create a new event instance.
     */
    public function __construct(int $gameId, int $revision, GamePlayer $player, array $positionsTable) {
        $this->gameId = $gameId;
        $this->revision = $revision;
        $this->player = $player->load('user');
        $this->positionsTable = $positionsTable;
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
        return 'game.new.player.joined';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array
     */
    public function broadcastWith(): array
    {
        $data = [
            'player' => new GamePlayerResource($this->player),
            'timestamp' => now()->toISOString(),
            'positions_table' => $this->positionsTable,
            'revision' => $this->revision,
        ];

        return $data;
    }
}
