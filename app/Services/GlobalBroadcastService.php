<?php

namespace App\Services;

use App\Events\PrivateMessageSent;
use App\Models\GameMessage;

class GlobalBroadcastService
{
    /**
     * Отправляет глобальное приватное сообщение отправителю и получателю
     */
    public function broadcastPrivateMessage(GameMessage $message): void
    {
        if (!$message->is_private || !$message->reply_to) {
            return;
        }

        // Отправляем сообщение отправителю (если есть)
        if ($message->user_id) {
            broadcast(new PrivateMessageSent($message, $message->user_id));
        }

        // Отправляем сообщение получателю
        broadcast(new PrivateMessageSent($message, $message->reply_to));
    }
} 