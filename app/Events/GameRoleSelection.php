<?php

namespace App\Events;

use App\Enums\Role;
use App\Models\Game;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class GameRoleSelection implements ShouldBroadcastNow, shouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $game;
    public $takenCards;
    /**
     * Create a new event instance.
     */
    public function __construct(Game $game, array $takenCards)
    {
        $this->game = $game->load([
            'players.user'
        ]);
        $this->takenCards = $takenCards;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('game.' . $this->game->id)
        ];
    }

    public function broadcastAs(): string
    {
        return 'game.role.selection';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array
     */
    public function broadcastWith(): array
    {
        $data = [
            'game_id' => $this->game->id,
            'total_players' => $this->game->total_players,
            'taken_cards' => $this->takenCards,
            'timestamp' => now()->toISOString(),
            'revision' => $this->game->revision,
        ];

        return $data;
    }
}
