<?php

namespace App\Events;

use App\Enums\GameStatus;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class GameStatusChange implements ShouldBroadcastNow, shouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $gameId,
        public GameStatus $status,
        public int $revision,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("game.{$this->gameId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'game.status.change';
    }

    public function broadcastWith(): array
    {
        return [
            'status' => $this->status,
            'timestamp' => now()->toISOString(),
            'revision' => $this->revision,
        ];
    }
}
