<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConversationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $partner = $this->user_id === $user->id 
            ? $this->replyToUser 
            : $this->user;

        return [
            'partner' => new UserResource($partner),
            'last_message' => [
                'id' => $this->id,
                'message' => $this->message,
                'created_at' => $this->created_at,
                'from_me' => $this->user_id === $user->id,
            ],
            'unread_count' => 0, // TODO: Implement unread count
        ];
    }
} 