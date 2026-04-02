<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Models\User;
class GameMessageResource extends JsonResource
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
            'game_id' => $this->game_id ?? null,
            'user_id' => $this->user_id,
            'message' => $this->message,
            'type' => $this->type,
            'phase' => $this->phase ?? null,
            'is_private' => $this->is_private,
            'reply_to' => $this->reply_to,
            'created_at' => $this->created_at,
            'user' => new UserResource($this->whenLoaded('user')),
            'target_user' => $this->when(($this->is_private && $this->reply_to) ||  $this->reply_to, function () {
                // Загружаем пользователя-получателя если это приватное сообщение
                $targetUser = User::find($this->reply_to);
                return $targetUser ? new UserResource($targetUser) : null;
            }),
        ];
    }
}
