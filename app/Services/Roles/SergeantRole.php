<?php

namespace App\Services\Roles;

use App\Services\Roles\AbstractRoleAction;
use App\Enums\ActionType;
use App\Enums\Role;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameAction;

class SergeantRole extends AbstractRoleAction
{
    public function getRole(): string
    {
        return 'sergeant';
    }

    public function getNightActionType(): ActionType
    {
        return ActionType::NONE;
    }

    public function canPerformNightAction(): bool
    {
        return false;
    }

    public function processNightAction(Game $game, GamePlayer $player, ?GamePlayer $target = null): void
    {
        // Sergeant не может совершать ночные действия
        return;
    }

    public function getAvailableTargets(Game $game, GamePlayer $player): array
    {
        // Sergeant не имеет целей для ночных действий
        return [];
    }

    public function isValidTarget(Game $game, GamePlayer $player, ?GamePlayer $target): bool
    {
        // Sergeant не может иметь целей для ночных действий
        return false;
    }

    public function processNightEffects(Game $game, array &$playerEffects): void
    {
        // Sergeant не имеет эффектов для ночных действий
        return;
    }

    protected function applyActionEffect(GameAction $action, array &$playerEffects): void
    {
        // Sergeant не имеет эффектов для ночных действий
        return;
    }

    /**
     * Sergeant может видеть роли проверенных игроков
     */
    public function canSeePlayerRole(GamePlayer $observer, GamePlayer $target): bool
    {
        // Sergeant может видеть:
        // 1. Роли мёртвых игроков (по умолчанию)
        // 2. Роли проверенных комиссаром игроков
        return !$target->is_alive || $target->is_checked || $target->role === Role::KOMISSAR;
    }
}
