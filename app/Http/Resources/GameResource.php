<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Models\User;
use App\Enums\GamePhase;
use Illuminate\Support\Facades\Auth;
use App\Managers\RoleManager;

class GameResource extends JsonResource
{
    private ?User $viewingUser = null;

    /**
     * Устанавливает пользователя, от имени которого просматривается ресурс
     */
    public function forUser(?User $user): self
    {
        $this->viewingUser = $user;
        return $this;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'creator_id' => $this->creator_id,
            'status' => $this->status,
            'phase' => $this->phase,
            'day_number' => $this->day_number,
            'max_players' => $this->max_players,
            'current_players' => $this->current_players,
            'game_type' => $this->game_type,
            'with_bots' => $this->with_bots,
            'choose_role' => $this->choose_role,
            'settings' => $this->getFilteredSettings(),
            'phase_started_at' => $this->phase_started_at,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'winner' => $this->winner,
            'nominated_player_id' => $this->nominated_player_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'creator' => new UserResource($this->whenLoaded('creator')),
            'players' => $this->transformPlayers(),
            'messages' => GameMessageResource::collection($this->whenLoaded('messages')),
            'actions' => $this->transformActions(),
            'revision' => $this->revision,
        ];
    }

    /**
     * Трансформирует игроков с учетом просматривающего пользователя
     */
    private function transformPlayers()
    {
        if (!$this->relationLoaded('players')) {
            return [];
        }

        $viewingUser = $this->viewingUser ?? Auth::user();
        $players = $this->sortedPlayers();

        return $players->map(function ($player) use ($viewingUser) {
            $player->setRelation('game', $player->game);
            return (new GamePlayerResource($player))->withRole()->forUser($viewingUser);
        });
    }

    /**
     * Трансформирует действия с учетом видимости для пользователя
     */
    private function transformActions()
    {
        if (!$this->relationLoaded('currentPhaseActions')) {
            return [];
        }

        $viewingUser = $this->viewingUser ?? Auth::user();
        $roleManager = app(RoleManager::class);

        // Находим игрока текущего пользователя
        $currentPlayer = null;
        if ($viewingUser) {
            $currentPlayer = $this->players->firstWhere('user_id', $viewingUser->id);
        }

        // Фильтруем действия ДО создания ресурсов
        $visibleActions = $this->currentPhaseActions->filter(function ($action) use ($roleManager, $currentPlayer) {
            if (!$currentPlayer) {
                return false;
            }
            return $roleManager->canSeeNightAction($currentPlayer, $action);
        });

        // Создаем ресурсы только для видимых действий
        return GameActionResource::collection($visibleActions);
    }

    /**
     * Фильтрует настройки для безопасности
     */
    private function getFilteredSettings()
    {
        $settings = $this->settings ?? [];

        // Для фазы выбора роли добавляем только количество доступных ролей
        if ($this->phase === GamePhase::ROLE_SELECTION && isset($this->settings['available_roles'])) {
            $settings['available_roles_count'] = count($this->settings['available_roles']);

            // Преобразуем selected_roles в массив занятых карт (без информации о том, кто их взял)
            $selectedRoles = (array)($this->settings['selected_roles'] ?? []);
            $settings['taken_cards'] = array_values($selectedRoles);
            
            // Добавляем информацию о выбранной карте текущего игрока
            $viewingUser = $this->viewingUser ?? Auth::user();

            if ($viewingUser) {
                $currentPlayer = $this->players->firstWhere('user_id', $viewingUser->id);

                if ($currentPlayer && isset($selectedRoles[$currentPlayer->id])) {
                    $settings['selected_role'] = $selectedRoles[$currentPlayer->id];
                }
            }
        }

        unset($settings['available_roles']);
        unset($settings['selected_roles']);

        return $settings;
    }
}
