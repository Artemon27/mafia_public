<?php

namespace App\Services;

use App\Enums\ActionType;
use App\Enums\GameEventStatus;
use App\Enums\GameEventType;
use App\Enums\GamePhase;
use App\Enums\MessageType;
use App\Managers\ActionManager;
use App\Services\GameMessageService;
use App\Services\GameBroadcastService;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePlayer;
use Illuminate\Support\Collection;

class GameEventService
{
    public function __construct(
        private ActionManager $actionManager,
        private GameMessageService $messageService,
        private GameBroadcastService $broadcastService
    ) {  
    }
    /**
     * Create a player action event
     */
    public function createPlayerActionEvent(
        Game $game,
        GamePlayer $player,
        ActionType $actionType,
        ?GamePlayer $target = null
    ): GameEvent {
        $event = GameEvent::create([
            'game_id' => $game->id,
            'player_id' => $player->id,
            'target_id' => $target?->id,
            'event_type' => GameEventType::PLAYER_ACTION,
            'action_type' => $actionType,
            'phase' => $game->phase,
            'day_number' => $game->day_number ?? 1,
            'status' => GameEventStatus::PENDING,
            'payload' => [
                'player_name' => $player->user->name,
                'target_name' => $target?->user->name,
            ],
        ]);

        return $event;
    }

    /**
     * Create a message event
     */
    public function createMessageEvent(
        Game $game,
        GamePlayer $player,
        string $message,
        MessageType $type = MessageType::CHAT,
        ?int $replyToUserId = null
    ): GameEvent {
        $event = GameEvent::create([
            'game_id' => $game->id,
            'player_id' => $player->id,
            'target_id' => null,
            'event_type' => GameEventType::MESSAGE,
            'action_type' => null,
            'phase' => $game->phase,
            'day_number' => $game->day_number ?? 1,
            'status' => GameEventStatus::PENDING,
            'payload' => [
                'message' => $message,
                'reply_to_user_id' => $replyToUserId,
                'player_name' => $player->user->name,
                'type' => $type,
            ],
        ]);

        return $event;
    }

    /**
     * Get pending events for a game
     */
    public function getPendingEvents(Game $game): Collection
    {
        return GameEvent::query()
            ->forGame($game->id)
            ->forDayNumber($game->day_number)
            ->forPhase($game->phase)
            ->pending()
            ->orderBy('created_at', 'asc')
            ->get();
    }

    /**
     * Mark event as applied
     */
    public function applyEvent(GameEvent $event): void
    {
        $event->update([
            'status' => GameEventStatus::APPLIED,
            'applied_at' => now(),
        ]);
    }

    /**
     * Cancel an event
     */
    public function cancelEvent(GameEvent $event, string $reason): void
    {
        $event->update([
            'status' => GameEventStatus::CANCELLED,
            'cancelled_at' => now(),
            'cancellation_reason' => $reason,
        ]);
    }

    /**
     * Cancel all pending events from an old phase
     */
    public function cancelOldPhaseEvents(Game $game, GamePhase $oldPhase): void
    {
        $events = GameEvent::query()
            ->forGame($game->id)
            ->forPhase($oldPhase)
            ->forDayNumber($game->day_number)
            ->pending()
            ->get();

        foreach ($events as $event) {
            $message = "Phase changed from {$oldPhase->value}";
            $this->cancelEvent($event, $message);
            $this->messageService->sendSystemMessage($game, $message);
        }
    }

    /**
     * Get event statistics for a game
     */
    public function getEventStatistics(Game $game): array
    {
        $events = GameEvent::forGame($game->id)->get();

        return [
            'total' => $events->count(),
            'pending' => $events->where('status', GameEventStatus::PENDING)->count(),
            'applied' => $events->where('status', GameEventStatus::APPLIED)->count(),
            'cancelled' => $events->where('status', GameEventStatus::CANCELLED)->count(),
        ];
    }

    /**
     * Process an event by routing it to the appropriate handler
     */
    public function processEvent(Game $game, GameEvent $event): void
    {
        match ($event->event_type) {
            GameEventType::PLAYER_ACTION => $this->processPlayerAction($game, $event),
            GameEventType::MESSAGE => $this->processMessage($game, $event),
            // Future event types can be added here
            // GameEventType::PHASE_CHANGE => $this->processPhaseChange($event, $game),
            // GameEventType::PLAYER_DEATH => $this->processPlayerDeath($event, $game),
        };
    }

    /**
     * Process a player action event
     */
    private function processPlayerAction(Game $game, GameEvent $event): void
    {
        // Get the action handler
        $action = $this->actionManager->getAction($event->action_type);

        if (!$action) {
            throw new \InvalidArgumentException("Unknown action type: {$event->action_type->value}");
        }

        // Execute the action (which will create GameAction and apply logic)
        $player = $game->players()->find($event->player_id);
        $target = $event->target_id ? $game->players()->find($event->target_id) : null;
        $action->validate($game, $player, $target);
        $action->execute($game, $player, $target);
    }

    /**
     * Process a message event
     */
    private function processMessage(Game $game, GameEvent $event): void
    {
        $payload = $event->payload;
        $player = $game->players()->find($event->player_id);

        if (!$player || !$player->is_alive) {
            throw new \Exception('Вы не можете отправлять сообщения');
        }

        // Проверяем ограничения по фазе
        $message = $payload['message'] ?? '';
        $replyToUserId = $payload['reply_to_user_id'] ?? null;

        $this->messageService->sendGameMessage($game, $player->user, $message, MessageType::CHAT, $replyToUserId);
    }
}
