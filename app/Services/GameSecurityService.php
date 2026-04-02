<?php

namespace App\Services;

use App\Models\Game;
use App\Models\GamePlayer;
use Illuminate\Support\Collection;
use App\Enums\Role;

class GameSecurityService
{
    public function __construct(
        private RoleManager $roleManager
    ) {}

    /**
     * Проверяет может ли пользователь видеть данные игры
     */
    public function canUserAccessGame(Game $game, $user): bool
    {
        return $game->players()->where('user_id', $user->id)->exists();
    }
}
