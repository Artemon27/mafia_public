<?php

namespace App\Services\Roles;

use App\Contracts\RoleActionInterface;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameAction;
use App\Enums\GamePhase;
use App\Enums\ActionType;
use Illuminate\Support\Facades\Log;

abstract class AbstractRoleAction implements RoleActionInterface
{
    /**
     * Get available alive players as targets (excluding self)
     */
    protected function getAlivePlayersExceptSelf(Game $game, GamePlayer $player): array
    {
        return $game->players()
            ->where('is_alive', true)
            ->where('id', '!=', $player->id)
            ->get()
            ->toArray();
    }

    /**
     * Get available alive players as targets (including self)
     */
    protected function getAlivePlayers(Game $game): array
    {
        return $game->players()
            ->where('is_alive', true)
            ->get()
            ->toArray();
    }

    /**
     * Check if target is alive and not the player themselves (unless allowed)
     */
    protected function isTargetAliveAndValid(GamePlayer $player, ?GamePlayer $target, bool $allowSelf = false): bool
    {
        if (!$target || !$target->is_alive) {
            return false;
        }

        if (!$allowSelf && $target->id === $player->id) {
            return false;
        }

        return true;
    }

    /**
     * Log role action
     */
    protected function logAction(string $action, GamePlayer $player, ?GamePlayer $target = null): void
    {
        $targetInfo = $target ? " on {$target->user->name}" : '';
        Log::info("Role action: {$player->user->name} ({$this->getRole()}) performed {$action}{$targetInfo}");
    }

    /**
     * Default implementation - most roles can perform night actions
     */
    public function canPerformNightAction(): bool
    {
        return true;
    }

    /**
     * Default implementation - most roles target other alive players
     */
    public function getAvailableTargets(Game $game, GamePlayer $player): array
    {
        return $this->getAlivePlayersExceptSelf($game, $player);
    }

    /**
     * Default implementation - target must be alive and not self
     */
    public function isValidTarget(Game $game, GamePlayer $player, ?GamePlayer $target): bool
    {
        return $this->isTargetAliveAndValid($player, $target, false);
    }

    /**
     * Default implementation for processing night effects
     */
    public function processNightEffects(Game $game, array &$playerEffects): void
    {
        // Base implementation does nothing - override in specific roles
    }

    protected function applyActionEffect(GameAction $action, array &$playerEffects): void
    {
        // Base implementation does nothing - override in specific roles
    }

    /**
     * Default implementation - can only see dead players' roles
     */
    public function canSeePlayerRole(GamePlayer $observer, GamePlayer $target): bool
    {
        // По умолчанию все роли могут видеть роли мёртвых игроков
        return !$target->is_alive;
    }

    /**
     * Default implementation - can only see day actions and own night actions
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

        // By default, night actions from other players are hidden
        return false;
    }

    /**
     * Default implementation - does nothing after death
     */
    public function afterDeath(Game $game, GamePlayer $player): void
    {
        // Base implementation does nothing - override in specific roles
    }
}
