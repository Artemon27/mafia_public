<?php

namespace App\Events;

use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Models\User;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PhaseChanged implements ShouldBroadcastNow, shouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $game;
    public $user;
    public $previousPhase;
    public $newPhase;

    /**
     * Create a new event instance.
     */
    public function __construct(Game $game, ?string $previousPhase, string $newPhase, User $user)
    {
        $this->previousPhase = $previousPhase;
        $this->newPhase = $newPhase;
        $this->user = $user;
        $this->game = $game;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        // Персонализированное событие для конкретного пользователя
        return [new PrivateChannel('user.' . $this->user->id . '.game.' . $this->game->id)];
    }

    /**
     * Get the data to broadcast.
     *
     * @return array
     */
    public function broadcastWith(): array
    {
        return [
            'previousPhase' => $this->previousPhase,
            'newPhase' => $this->newPhase,
            'timeLimit' => $this->game->phase->getTimeLimit(),
            'dayNumber' => $this->game->day_number,
            'phaseStartedAt' => $this->game->phase_started_at,
            'timestamp' => now()->toISOString(),
            'revision' => $this->game->revision,
        ];
    }
}
