<?php

namespace App\Services\Roles;

use App\Services\Roles\AbstractRoleAction;
use App\Enums\ActionType;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Enums\Role;

class CitizenRole extends AbstractRoleAction
{
    public function getRole(): string
    {
        return 'citizen';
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
        // Граждане не могут совершать ночные действия
        return;
    }

    public function getAvailableTargets(Game $game, GamePlayer $player): array
    {
        // Граждане не имеют целей для ночных действий
        return [];
    }

    public function isValidTarget(Game $game, GamePlayer $player, ?GamePlayer $target): bool
    {
        // Граждане не могут выбирать цели ночью
        return false;
    }
}
