<?php

namespace App\Managers;

use App\Actions\Game\ExecuteAction;
use App\Actions\Game\HealAction;
use App\Actions\Game\KillAction;
use App\Actions\Game\PardonAction;
use App\Actions\Game\StabAction;
use App\Actions\Game\VoteAction;
use App\Actions\Game\CheckAction;
use App\Contracts\GameActionInterface;
use App\Enums\ActionType;
use App\Models\Game;
use App\Models\GamePlayer;

class ActionManager
{
    /**
     * @var array<string, GameActionInterface>
     */
    private array $actions = [];

    public function __construct()
    {
        $this->registerActions();
    }

    /**
     * Register all game actions
     */
    private function registerActions(): void
    {
        $this->registerAction(new VoteAction());
        $this->registerAction(new KillAction());
        $this->registerAction(new StabAction());
        $this->registerAction(new HealAction());
        $this->registerAction(new CheckAction());
        $this->registerAction(new ExecuteAction());
        $this->registerAction(new PardonAction());
    }

    /**
     * Register a single action
     */
    public function registerAction(GameActionInterface $action): void
    {
        $this->actions[$action->getActionType()] = $action;
    }

    /**
     * Get action handler by action type
     */
    public function getAction(ActionType $actionType): ?GameActionInterface
    {
        return $this->actions[$actionType->value] ?? null;
    }

    /**
     * Execute an action
     */
    public function execute(ActionType $actionType, Game $game, GamePlayer $player, ?GamePlayer $target = null): void
    {
        $action = $this->getAction($actionType);

        if (!$action) {
            throw new \InvalidArgumentException("Unknown action type: {$actionType->value}");
        }

        // Validate the action first
        $action->validate($game, $player, $target);

        // Execute the action
        $action->execute($game, $player, $target);
    }

    /**
     * Check if action requires a target
     */
    public function requiresTarget(ActionType $actionType): bool
    {
        $action = $this->getAction($actionType);
        return $action ? $action->requiresTarget() : false;
    }

    /**
     * Get all registered action types
     */
    public function getRegisteredActions(): array
    {
        return array_keys($this->actions);
    }

    /**
     * Check if action type is registered
     */
    public function isRegistered(ActionType $actionType): bool
    {
        return isset($this->actions[$actionType->value]);
    }
}
