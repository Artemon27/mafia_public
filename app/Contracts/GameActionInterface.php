<?php

namespace App\Contracts;

use App\Enums\GamePhase;
use App\Models\Game;
use App\Models\GamePlayer;

interface GameActionInterface
{
    /**
     * Execute the game action
     */
    public function execute(Game $game, GamePlayer $player, ?GamePlayer $target = null): void;

    /**
     * Validate if the action can be performed
     */
    public function validate(Game $game, GamePlayer $player, ?GamePlayer $target = null): void;

    /**
     * Get the required game phase for this action
     */
    public function getRequiredPhase(): GamePhase;

    /**
     * Check if this action requires a target
     */
    public function requiresTarget(): bool;

    /**
     * Get the action type this handler manages
     */
    public function getActionType(): string;
}
