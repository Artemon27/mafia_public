<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Managers\RoleManager;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use App\Enums\GameStatus;

class GamePlayerResource extends JsonResource
{
    private ?User $viewingUser = null;
    private bool $withRole = false;

    /**
     * Устанавливает пользователя, от имени которого просматривается ресурс
     */
    public function forUser(?User $user): self
    {
        $this->viewingUser = $user;
        return $this;
    }

    /**
     * Устанавливает, чтобы показывать роль
     */
    public function withRole(): self
    {
        $this->withRole = true;
        return $this;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($this->withRole) {
            $currentUser = $this->viewingUser ?? Auth::user();

            // Определяем видимую роль
            if ($this->game->status === GameStatus::FINISHED) {
                // Когда игра закончена, показываем все роли
                $role = $this->role;
            } else {
                // Во время игры используем логику видимости ролей
                $role = $this->determineVisibleRole($currentUser);
            }
        } else {
            $role = null;
        }

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'role' => $role,
            'is_alive' => $this->is_alive,
            'is_bot' => $this->is_bot,
            'is_checked' => $this->is_checked,
            'joined_at' => $this->joined_at,
            'eliminated_at' => $this->eliminated_at,
            'elimination_reason' => $this->elimination_reason,
            'user' => new UserResource($this->whenLoaded('user')),
        ];
    }

    /**
     * Определяет, какую роль показать пользователю
     */
    private function determineVisibleRole($currentUser): ?Role
    {
        // Если нет текущего пользователя, не показываем роль
        if (!$currentUser) {
            return null;
        }

        // Если это сам игрок, всегда показываем его роль
        if ($this->user_id === $currentUser->id) {
            return $this->role;
        }

        // Ищем игрока текущего пользователя в этой игре
        $currentPlayer = $this->game->players->firstWhere('user_id', $currentUser->id);

        if (!$currentPlayer) {
            return null; // Пользователь не участвует в этой игре
        }

        // Используем RoleManager для проверки видимости роли
        $roleManager = app(RoleManager::class);

        if ($roleManager->canSeePlayerRole($currentPlayer, $this->resource)) {
            return $this->role;
        }

        return null; // Роль скрыта
    }
}
