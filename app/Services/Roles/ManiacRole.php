<?php

namespace App\Services\Roles;

use App\Services\Roles\AbstractRoleAction;
use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameAction;

class ManiacRole extends AbstractRoleAction
{
    public function getRole(): string
    {
        return 'maniac';
    }

    public function getNightActionType(): ActionType
    {
        return ActionType::STAB;
    }

    public function canPerformNightAction(): bool
    {
        return true;
    }

    public function processNightAction(Game $game, GamePlayer $player, ?GamePlayer $target = null): void
    {
        if ($target) {
            // Логика убийства будет обработана в GameService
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
               $target->id !== $player->id &&
               $target->game_id === $game->id;
    }

        public function processNightEffects(Game $game, array &$playerEffects): void
    {
        // Получаем все действия маньяка за эту ночь
        $maniacActions = $game->actions()
            ->where('phase', GamePhase::NIGHT)
            ->where('round', $game->day_number)
            ->where('action_type', ActionType::STAB)
            ->with(['target', 'player'])
            ->get();

        foreach ($maniacActions as $action) {
            if ($action->target && $action->target->is_alive) {
                $this->applyActionEffect($action, $playerEffects);
            }
        }
    }

    protected function applyActionEffect(GameAction $action, array &$playerEffects): void
    {
        $targetId = $action->target->id;

        if ($action->action_type === ActionType::STAB) {
            $playerEffects[$targetId]['stab_attempts']++;
            $playerEffects[$targetId]['killers'][] = $action->player->user->name . ' (Маньяк)';
        }
    }
}
