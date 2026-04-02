<?php

namespace App\Managers;

use App\Contracts\RoleActionInterface;
use App\Enums\Role;
use App\Enums\ActionType;
use App\Services\Roles\CitizenRole;
use App\Services\Roles\MafiaRole;
use App\Services\Roles\ManiacRole;
use App\Services\Roles\DoctorRole;
use App\Services\Roles\KomissarRole;
use App\Services\Roles\SergeantRole;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameAction;

class RoleManager
{
    /**
     * @var array<string, RoleActionInterface>
     */
    private array $roleHandlers = [];

    public function __construct()
    {
        $this->registerDefaultRoles();
    }

    /**
     * Register default roles
     */
    private function registerDefaultRoles(): void
    {
        $this->registerRole(new CitizenRole());
        $this->registerRole(new MafiaRole());
        $this->registerRole(new ManiacRole());
        $this->registerRole(new DoctorRole());
        $this->registerRole(new KomissarRole());
        $this->registerRole(new SergeantRole());
    }

    /**
     * Register a new role handler
     */
    public function registerRole(RoleActionInterface $roleHandler): void
    {
        $this->roleHandlers[$roleHandler->getRole()] = $roleHandler;
    }

    /**
     * Get role handler by role name
     */
    public function getRoleHandler(Role $role): ?RoleActionInterface
    {
        return $this->roleHandlers[$role->value] ?? null;
    }

    /**
     * Get all registered roles
     */
    public function getAllRoles(): array
    {
        return array_keys($this->roleHandlers);
    }

    /**
     * Get roles that can perform night actions
     */
    public function getActiveNightRoles(): array
    {
        return array_filter($this->roleHandlers, function (RoleActionInterface $handler) {
            return $handler->canPerformNightAction();
        });
    }

    /**
     * Process night action for a player
     */
    public function processNightAction(Game $game, GamePlayer $player, ?GamePlayer $target = null): bool
    {
        $roleHandler = $this->getRoleHandler($player->role);

        if (!$roleHandler) {
            throw new \InvalidArgumentException("Unknown role: {$player->role}");
        }

        if (!$roleHandler->canPerformNightAction()) {
            return false;
        }

        if ($target && !$roleHandler->isValidTarget($game, $player, $target)) {
            throw new \InvalidArgumentException("Invalid target for role {$player->role}");
        }

        $roleHandler->processNightAction($game, $player, $target);
        return true;
    }

    /**
     * Get available targets for a player's role
     */
    public function getAvailableTargets(Game $game, GamePlayer $player): array
    {
        $roleHandler = $this->getRoleHandler($player->role);

        if (!$roleHandler) {
            return [];
        }

        return $roleHandler->getAvailableTargets($game, $player);
    }

    /**
     * Get night action type for a role
     */
    public function getNightActionType(Role $role): ActionType
    {
        $roleHandler = $this->getRoleHandler($role);
        return $roleHandler ? $roleHandler->getNightActionType() : ActionType::NONE;
    }

    /**
     * Check if role can perform night actions
     */
    public function canPerformNightAction(Role $role): bool
    {
        $roleHandler = $this->getRoleHandler($role);
        return $roleHandler ? $roleHandler->canPerformNightAction() : false;
    }

    /**
     * Check if observer can see target's role
     */
    public function canSeePlayerRole(GamePlayer $observer, GamePlayer $target): bool
    {
        $roleHandler = $this->getRoleHandler($observer->role);
        return $roleHandler ? $roleHandler->canSeePlayerRole($observer, $target) : false;
    }

    /**
     * Get visible roles for a player
     */
    public function getVisibleRoles(Game $game, GamePlayer $observer): array
    {
        $visibleRoles = [];

        foreach ($game->players as $player) {
            if ($this->canSeePlayerRole($observer, target: $player)) {
                $visibleRoles[$player->id] = $player->role;
            }
        }

        return $visibleRoles;
    }

    /**
     * Check if observer can see a specific night action
     */
    public function canSeeNightAction(GamePlayer $observer, GameAction $action): bool
    {
        $roleHandler = $this->getRoleHandler($observer->role);
        return $roleHandler ? $roleHandler->canSeeNightAction($observer, $action) : false;
    }

    /**
     * Action to perform after the player dies
     */
    public function afterDeath(Game $game, GamePlayer $player): void
    {
        $roleHandler = $this->getRoleHandler($player->role);

        if ($roleHandler) {
            $roleHandler->afterDeath($game, $player);
        }
    }
}
