<?php

namespace App\Services\Roles;

use App\Services\Roles\AbstractRoleAction;
use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameAction;
use App\Enums\Role;

class MafiaRole extends AbstractRoleAction
{
    public function getRole(): string
    {
        return 'mafia';
    }

    public function getNightActionType(): ActionType
    {
        return ActionType::KILL;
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
        // Получаем все действия мафии за эту ночь
        $mafiaActions = $game->actions()
            ->where('phase', GamePhase::NIGHT)
            ->where('round', $game->day_number)
            ->where('action_type', ActionType::KILL)
            ->with(['target', 'player'])
            ->get();

        if ($mafiaActions->isEmpty()) {
            return;
        }

        // Подсчитываем голоса за каждую цель
        $voteCount = [];
        $validActions = [];

        foreach ($mafiaActions as $action) {
            if ($action->target && $action->target->is_alive) {
                $targetId = $action->target->id;
                $voteCount[$targetId] = ($voteCount[$targetId] ?? 0) + 1;
                $validActions[$targetId] = $action;
            }
        }

        if (empty($voteCount)) {
            return;
        }

        // Находим максимальное количество голосов
        $maxVotes = max($voteCount);
        $topTargets = array_keys(array_filter($voteCount, fn($votes) => $votes === $maxVotes));

        // Выбираем цель: либо единственную с максимальными голосами, либо случайную среди них
        $chosenTargetId = count($topTargets) === 1 ? $topTargets[0] : $topTargets[array_rand($topTargets)];
        $chosenAction = $validActions[$chosenTargetId];

        // Применяем эффект только к выбранной цели
        $this->applyActionEffect($chosenAction, $playerEffects);
    }
    protected function applyActionEffect(GameAction $action, array &$playerEffects): void
    {
        $targetId = $action->target->id;

        if ($action->action_type === ActionType::KILL) {
            $playerEffects[$targetId]['kill_attempts']++;
            $playerEffects[$targetId]['killers'][] = $action->player->user->name . ' (Мафия)';
        }
    }

    public function canSeePlayerRole(GamePlayer $observer, GamePlayer $target): bool
    {
        // Мафия видит мёртвых игроков и других мафиози
        return !$target->is_alive || $target->role === Role::MAFIA;
    }

    /**
     * Мафия может видеть ночные действия других мафиози
     */
    public function canSeeNightAction(GamePlayer $observer, GameAction $action): bool
    {
        // Day actions are visible to everyone
        if (!$action->action_type->isNightAction()) {
            return true;
        }

        // Players can always see their own actions
        if ($action->player_id === $observer->id) {
            return true;
        }

        // Mafia can see other mafia's night actions
        $actionPlayer = $action->player;
        if ($actionPlayer && $actionPlayer->role === Role::MAFIA) {
            return true;
        }

        return false;
    }
}
