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

class GameUpdated implements ShouldBroadcastNow, shouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $game;
    public $user;

    /**
     * Create a new event instance.
     */
    public function __construct(Game $game, User $user)
    {
        $this->game = $game->load([
            'players.user',
            'creator',
            'messages'
        ]);
        $this->user = $user;

        // Загружаем действия текущей фазы вручную для надежности
        $currentPhaseActions = $this->game->actions()
            ->with(['player.user', 'target.user'])
            ->where('round', $this->game->day_number)
            ->where('phase', $this->game->phase)
            ->get();

        $this->game->setRelation('currentPhaseActions', $currentPhaseActions);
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
        $gameResource = (new GameResource($this->game))->forUser($this->user);

        return [
            'game' => $gameResource,
            'timestamp' => now()->toISOString(),
        ];
    }
}
