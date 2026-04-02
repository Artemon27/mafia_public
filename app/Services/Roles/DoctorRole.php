<?php

namespace App\Services\Roles;

use App\Services\Roles\AbstractRoleAction;
use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameAction;
use App\Enums\Role;

class DoctorRole extends AbstractRoleAction
{
    public function getRole(): string
    {
        return 'doctor';
    }

    public function getNightActionType(): ActionType
    {
        return ActionType::HEAL;
    }

    public function canPerformNightAction(): bool
    {
        return true;
    }

    public function processNightAction(Game $game, GamePlayer $player, ?GamePlayer $target = null): void
    {
        if ($target) {
            // Логика лечения будет обработана в GameService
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
        // Получаем все действия докторов за эту ночь
        $doctorActions = $game->actions()
            ->where('phase', GamePhase::NIGHT)
            ->where('round', $game->day_number)
            ->where('action_type', ActionType::HEAL)
            ->with(['target', 'player'])
            ->get();

        foreach ($doctorActions as $action) {
            if ($action->target && $action->target->is_alive) {
                $this->applyActionEffect($action, $playerEffects);
            }
        }
    }

    protected function applyActionEffect(GameAction $action, array &$playerEffects): void
    {
        $targetId = $action->target->id;

        if ($action->action_type === ActionType::HEAL) {
            $playerEffects[$targetId]['heal_attempts']++;
            $playerEffects[$targetId]['healers'][] = $action->player->user->name . ' (Доктор)';
        }
    }
}
