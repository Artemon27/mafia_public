<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class GameNominatedPlayerEvent implements ShouldBroadcastNow, shouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $gameId;
    public $revision;
    public $nominatedPlayerId;
    /**
     * Create a new event instance.
     */
    public function __construct(int $gameId, int $revision, int $nominatedPlayerId) {
        $this->gameId = $gameId;
        $this->revision = $revision;
        $this->nominatedPlayerId = $nominatedPlayerId;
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
        return 'game.nominated.player';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array
     */
    public function broadcastWith(): array
    {
        $data = [
            'nominated_player_id' => $this->nominatedPlayerId,
            'timestamp' => now()->toISOString(),
            'revision' => $this->revision,
        ];

        return $data;
    }
}
