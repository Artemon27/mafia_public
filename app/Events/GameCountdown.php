<?php

namespace App\Events;

use App\Models\Game;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class GameCountdown implements ShouldBroadcastNow, shouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Game $game,
        public int $secondsRemaining
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("game.{$this->game->id}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'game.countdown';
    }

    public function broadcastWith(): array
    {
        return [
            'game_id' => $this->game->id,
            'phase' => $this->game->phase,
            'seconds_remaining' => $this->secondsRemaining,
            'revision' => $this->game->revision,
        ];
    }
}
