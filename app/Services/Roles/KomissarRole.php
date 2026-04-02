<?php

namespace App\Services\Roles;

use App\Events\KomissarCheck;
use App\Services\Roles\AbstractRoleAction;
use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameAction;
use App\Enums\Role;
use App\Services\GameBroadcastService;
use App\Services\GameMessageService;

class KomissarRole extends AbstractRoleAction
{
    public function getRole(): string
    {
        return 'komissar';
    }

    public function getNightActionType(): ActionType
    {
        return ActionType::CHECK;
    }

    public function canPerformNightAction(): bool
    {
        return true;
    }

    public function processNightAction(Game $game, GamePlayer $player, ?GamePlayer $target = null): void
    {
        if ($target) {
            // Комиссар может видеть роль проверенного игрока
            $target->update(['is_checked' => true]);
            broadcast(new KomissarCheck($game->id, $game->revision, $player->user_id, $target->id, $target->role));
            $sergeant = $game->players()->where('role', Role::SERGEANT)->first();

            if ($sergeant) {
                broadcast(new KomissarCheck($game->id, $game->revision, $sergeant->user_id, $target->id, $target->role));
            }

            GameBroadcastService::markBroadcast();
        }
    }

    public function getAvailableTargets(Game $game, GamePlayer $player): array
    {
        return $game->players()
            ->where('is_alive', true)
            ->where('id', '!=', $player->id)
            ->get()
            ->toArray();
    }

    public function isValidTarget(Game $game, GamePlayer $player, ?GamePlayer $target): bool
    {
        if (!$target) {
            return false;
        }

        return $target->is_alive &&
            $target->game_id === $game->id;
    }

    public function processNightEffects(Game $game, array &$playerEffects): void
    {
        // Получаем все действия комиссара за эту ночь
        $komisarActions = $game->actions()
            ->where(column: 'phase', operator: GamePhase::NIGHT)
            ->where(column: 'round', operator: $game->day_number)
            ->where(column: 'action_type', operator: ActionType::CHECK)
            ->with(relations: ['target', 'player'])
            ->get();

        foreach ($komisarActions as $action) {
            if ($action->target && $action->target->is_alive) {
                $this->applyActionEffect($action, $playerEffects);
                $this->processNightAction($game, $action->player, $action->target);
            }
        }
    }

    protected function applyActionEffect(GameAction $action, array &$playerEffects): void
    {
        $targetId = $action->target->id;

        if ($action->action_type === ActionType::CHECK) {
            $playerEffects[$targetId]['check_attempts']++;
            $playerEffects[$targetId]['checkers'][] = $action->player->user->name . ' (Комиссар)';
        }
    }

    /**
     * Комиссар может видеть роли проверенных игроков
     */
    public function canSeePlayerRole(GamePlayer $observer, GamePlayer $target): bool
    {
        // Комиссар может видеть:
        // 1. Роли мёртвых игроков (по умолчанию)
        // 2. Роли проверенных им игроков
        return !$target->is_alive || $target->is_checked || $target->role === Role::SERGEANT;
    }

    /**
     * Action to perform after the komissar dies
     */
    public function afterDeath(Game $game, GamePlayer $player): void
    {
        // Сержант становится комиссаром после своей смерти
        $sergeant = $game->players()->where('role', Role::SERGEANT)->first();

        if ($sergeant) {
            $sergeant->update(['role' => Role::KOMISSAR]);
            $message = 'Сержант становится комиссаром';
            app(GameBroadcastService::class)->broadcastGameRole($game, $sergeant->user_id, $sergeant->id, Role::KOMISSAR);
            app(GameMessageService::class)->sendSystemMessage($game, $message);
        }
    }
}
