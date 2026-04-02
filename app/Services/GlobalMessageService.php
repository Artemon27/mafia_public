<?php

namespace App\Services;

use App\Models\GameMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GlobalMessageService
{
    public function __construct(
        private GameMessageService $messageService
    ) {}

    /**
     * Отправляет глобальное приватное сообщение
     */
    public function sendPrivateMessage(User $from, User $to, string $message): ?GameMessage
    {
        try {
            return DB::transaction(function () use ($from, $to, $message) {
                // Создаем глобальное приватное сообщение (game_id = null)
                $gameMessage = $this->messageService->createMessage(
                    gameId: null, // Глобальное сообщение
                    userId: $from->id,
                    message: $message,
                    type: 'private',
                    expectedPhase: null,
                    isPrivate: true,
                    replyToUserId: $to->id
                );

                if ($gameMessage) {
                    // Отправляем через глобальный broadcast
                    app(GlobalBroadcastService::class)->broadcastPrivateMessage($gameMessage);
                }

                return $gameMessage;
            });
        } catch (\Exception $e) {
            Log::error("Error sending global private message", [
                'error' => $e->getMessage(),
                'from_user_id' => $from->id,
                'to_user_id' => $to->id,
                'message' => $message
            ]);
            return null;
        }
    }

    /**
     * Получает все приватные диалоги для пользователя
     */
    public function getPrivateConversations(User $user)
    {
        return GameMessage::where('game_id', null)
            ->where('is_private', true)
            ->where(function ($query) use ($user) {
                $query->where('user_id', $user->id)
                      ->orWhere('reply_to', $user->id);
            })
            ->with(['user', 'replyToUser'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->groupBy(function ($message) use ($user) {
                // Группируем по собеседнику
                return $message->user_id === $user->id 
                    ? $message->reply_to 
                    : $message->user_id;
            })
            ->map(function ($messages) {
                return $messages->first(); // Возвращаем последнее сообщение для каждого собеседника
            })
            ->values();
    }

    /**
     * Получает историю сообщений с конкретным пользователем
     */
    public function getConversationHistory(User $user, User $partner, int $limit = 50)
    {
        return GameMessage::where('game_id', null)
            ->where('is_private', true)
            ->where(function ($query) use ($user, $partner) {
                $query->where(function ($subQuery) use ($user, $partner) {
                    $subQuery->where('user_id', $user->id)
                             ->where('reply_to', $partner->id);
                })->orWhere(function ($subQuery) use ($user, $partner) {
                    $subQuery->where('user_id', $partner->id)
                             ->where('reply_to', $user->id);
                });
            })
            ->with(['user'])
            ->orderBy('created_at', 'asc')
            ->limit($limit)
            ->get();
    }

    /**
     * Получает количество непрочитанных сообщений от конкретного пользователя
     */
    private function getUnreadCount(int $userId, int $partnerId): int
    {
        // Пока что возвращаем 0, в будущем можно добавить таблицу для отслеживания прочитанных сообщений
        return 0;
    }

    /**
     * Проверяет, может ли пользователь отправить сообщение другому пользователю
     */
    public function canSendMessage(User $from, User $to): bool
    {
        // Базовые проверки
        if ($from->id === $to->id) {
            return false;
        }

        // Здесь можно добавить дополнительные проверки:
        // - блокировка пользователей
        // - ограничения по ролям
        // - временные ограничения

        return true;
    }
}