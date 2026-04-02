<?php

namespace App\Events;

use App\Models\Game;
use App\Models\GameAction;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class VoteActionEvent implements ShouldBroadcastNow, shouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $game;
    public $action;
    /**
     * Create a new event instance.
     */
    public function __construct(Game $game, GameAction $action)
    {
        $this->game = $game;
        $this->action = $action;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('game.' . $this->action->game_id)
        ];
    }

    public function broadcastAs(): string
    {
        return 'game.vote.action';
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
            'timestamp' => now()->toISOString(),
            'revision' => $this->game->revision,
        ];

        return $data;
    }
}
