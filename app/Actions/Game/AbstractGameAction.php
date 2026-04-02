<?php

namespace App\Actions\Game;

use App\Contracts\GameActionInterface;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Events\MessageSent;
use App\Models\Game;
use App\Models\GameMessage;
use App\Models\GamePlayer;
use App\Services\GameMessageService;
use App\Services\GameBroadcastService;

abstract class AbstractGameAction implements GameActionInterface
{
    protected GameMessageService $messageService;

    public function __construct()
    {
        $this->messageService = new GameMessageService();
    }
    /**
     * Common validation for all game actions
     */
    protected function validateCommon(Game $game, GamePlayer $player, ?GamePlayer $target = null): void
    {
        // Check if game is active
        if ($game->status !== GameStatus::IN_PROGRESS) {
            throw new \Exception('Игра не активна');
        }

        // Check if player is alive
        if (!$player->is_alive) {
            throw new \Exception('Вы не можете совершать действия');
        }

        // Check if correct phase
        if ($game->phase !== $this->getRequiredPhase()) {
            $phaseName = $this->getRequiredPhase()->getDisplayName();
            throw new \Exception("Это действие доступно только в фазе '{$phaseName}'");
        }

        // Check target requirements
        if ($this->requiresTarget() && !$target) {
            throw new \Exception('Для этого действия требуется цель');
        }

        // Validate target if provided
        if ($target) {
            $this->validateTarget($game, $player, $target);
        }
    }

    /**
     * Validate target player
     */
    protected function validateTarget(Game $game, GamePlayer $player, GamePlayer $target): void
    {
        // Check if target is in the same game
        if ($target->game_id !== $game->id) {
            throw new \Exception('Недопустимая цель');
        }

        // Check if target is alive
        if (!$target->is_alive) {
            throw new \Exception('Цель уже мертва');
        }

        // Check if not targeting self (can be overridden)
        if (!$this->canTargetSelf() && $target->id === $player->id) {
            throw new \Exception('Нельзя выбирать себя');
        }
    }

    /**
     * Send system message to game
     */
    protected function sendSystemMessage(Game $game, string $message, bool $isPrivate = false, ?int $replyToUserId = null): ?GameMessage
    {
        return $this->messageService->sendSystemMessage($game, $message, $isPrivate, $replyToUserId);
    }

    /**
     * Send action notification
     */
    protected function sendActionNotification(Game $game, GamePlayer $player, string $actionName, ?GamePlayer $target = null): void
    {
        $message = $target
            ? "{$player->user->name} {$actionName} против {$target->user->name}"
            : "{$player->user->name} {$actionName}";

        $this->sendSystemMessage($game, $message);
    }

    /**
     * Check if this action can target self (default: false)
     */
    protected function canTargetSelf(): bool
    {
        return false;
    }

    /**
     * Default implementation of validate - calls common validation
     */
    public function validate(Game $game, GamePlayer $player, ?GamePlayer $target = null): void
    {
        $this->validateCommon($game, $player, $target);
    }
}
