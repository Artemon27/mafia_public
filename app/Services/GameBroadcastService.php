<?php

namespace App\Services;

use App\Enums\Role;
use App\Events\GameCountdown;
use App\Events\GameNewPlayerJoinedEvent;
use App\Events\GameNightActionEvent;
use App\Events\GameNominatedPlayerEvent;
use App\Events\GameRoleSent;
use App\Events\GameStatusChange;
use App\Events\GameUpdated;
use App\Events\PhaseChanged;
use App\Events\GameMessageSent;
use App\Events\GameRoleSelection;
use App\Events\LobbyMessageSent;
use App\Events\EliminatePlayer;
use App\Models\Game;
use App\Models\GameAction;
use App\Models\GameMessage;
use App\Models\GamePlayer;

class GameBroadcastService
{
    private static bool $hasBroadcastsInCurrentCycle = false;

    public static function startTracking(): void
    {
        self::$hasBroadcastsInCurrentCycle = false;
    }

    public static function hasBroadcasts(): bool
    {
        return self::$hasBroadcastsInCurrentCycle;
    }

    public static function markBroadcast(): void
    {
        self::$hasBroadcastsInCurrentCycle = true;
    }

    /**
     * Отправляет персонализированные обновления игры всем участникам
     */
    public function broadcastGameUpdate(Game $game): void
    {
        self::markBroadcast();
        // 1. Отправляем персонализированные сообщения на персональные каналы
        $users = $game->players()->with('user')->get()->pluck('user')->filter();

        foreach ($users as $user) {
            //broadcast(new GameUpdated($game, $user));
        }
    }

    /**
     * Отправляет персонализированные события смены фазы всем участникам
     */
    public function broadcastPhaseChanged(Game $game, ?string $previousPhase, string $newPhase): void
    {
        self::markBroadcast();
        // Отправляем персонализированные сообщения на персональные каналы
        $users = $game->players()->with('user')->get()->pluck('user')->filter();

        foreach ($users as $user) {
            // Каждый пользователь получает персонализированное сообщение о смене фазы
            broadcast(new PhaseChanged($game, $previousPhase, $newPhase, $user));
        }
    }

    /**
     * Отправляет персонализированные сообщения всем участникам игры
     */
    public function broadcastGameMessage(GameMessage $message): void
    {
        self::markBroadcast();
        // Если это приватное сообщение, обрабатываем отдельно (независимо от game_id)
        if ($message->is_private && $message->reply_to) {
            app(GlobalBroadcastService::class)->broadcastPrivateMessage($message);
            return;
        }

        // Если это сообщение лобби (публичное), отправляем без персонализации
        if ($message->game_id === null) {
            broadcast(new LobbyMessageSent($message));
            return;
        }

        // Загружаем игру с игроками
        $game = $message->game()->first();
        if (!$game) {
            return;
        }

        broadcast(new GameMessageSent($message));
    }

    public function broadcastGameRole(Game $game, int $forUserId, int $playerId, Role $role): void
    {
        self::markBroadcast();
        broadcast(new GameRoleSent($game->id, $game->revision, $forUserId, $playerId, $role));
    }

    public function broadcastGameRoleSelection(Game $game, array $takenCards): void
    {
        self::markBroadcast();
        broadcast(new GameRoleSelection($game, $takenCards));
    }

    public function broadcastEliminatePlayer(Game $game, int $playerId, Role $playerRole): void
    {
        self::markBroadcast();
        broadcast(new EliminatePlayer($game->id, $game->revision, $playerId, $playerRole));
    }

    public function broadcastGameCountdown(Game $game, int $secondsRemaining): void
    {
        self::markBroadcast();
        broadcast(new GameCountdown($game, $secondsRemaining));
    }

    public function broadcastStatusChanged(Game $game): void
    {
        self::markBroadcast();
        broadcast(new GameStatusChange($game->id, $game->status, $game->revision));
    }

    public function broadcastNewPlayerJoined(Game $game, GamePlayer $player, Array $positionsTable): void
    {
        self::markBroadcast();
        broadcast(new GameNewPlayerJoinedEvent($game->id, $game->revision, $player, $positionsTable));
    }

    public function broadcastNominatedPlayer(Game $game, int $nominatedPlayerId): void
    {
        self::markBroadcast();
        broadcast(new GameNominatedPlayerEvent($game->id, $game->revision, $nominatedPlayerId));
    }

    public function broadcastNightAction(Game $game, int $playerUserId, GameAction $action, int $playerId, int $targetId): void
    {
        broadcast(new GameNightActionEvent($game->id, $game->revision, $playerUserId, $action, $playerId, $targetId));
    }
}
