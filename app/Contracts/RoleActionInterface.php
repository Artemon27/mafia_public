<?php

namespace App\Contracts;

use App\Enums\ActionType;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameAction;

interface RoleActionInterface
{
    /**
     * Get the role name
     */
    public function getRole(): string;

    /**
     * Get the night action type for this role
     */
    public function getNightActionType(): ActionType;

    /**
     * Check if this role can perform night actions
     */
    public function canPerformNightAction(): bool;

    /**
     * Process the night action for this role
     */
    public function processNightAction(Game $game, GamePlayer $player, ?GamePlayer $target = null): void;

    /**
     * Get available targets for this role's night action
     */
    public function getAvailableTargets(Game $game, GamePlayer $player): array;

    /**
     * Validate if the target is valid for this role's action
     */
    public function isValidTarget(Game $game, GamePlayer $player, ?GamePlayer $target): bool;

    /**
     * Process night effects for this role and apply them to playerEffects array
     */
    public function processNightEffects(Game $game, array &$playerEffects): void;

    /**
     * Check if this role can see another player's role
     */
    public function canSeePlayerRole(GamePlayer $observer, GamePlayer $target): bool;

    /**
     * Check if this role can see night actions from another player
     */
    public function canSeeNightAction(GamePlayer $observer, GameAction $action): bool;

    /**
     * Action to perform after the player dies
     */
    public function afterDeath(Game $game, GamePlayer $player): void;
}
