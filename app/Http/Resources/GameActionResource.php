<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GameActionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'game_id' => $this->game_id,
            'player_id' => $this->player_id,
            'target_id' => $this->target_id,
            'action_type' => $this->action_type,
            'phase' => $this->phase,
            'round' => $this->round,
            'created_at' => $this->created_at,
            'player' => $this->whenLoaded('player', function () {
                return [
                    'id' => $this->player->id,
                    'user' => [
                        'id' => $this->player->user->id,
                        'name' => $this->player->user->name,
                    ]
                ];
            }),
            'target' => $this->whenLoaded('target', function () {
                return $this->target ? [
                    'id' => $this->target->id,
                    'user' => [
                        'id' => $this->target->user->id,
                        'name' => $this->target->user->name,
                    ]
                ] : null;
            }),
        ];
    }
}
