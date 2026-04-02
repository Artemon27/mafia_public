<?php

namespace App\Services;

use App\Enums\GamePhase;
use App\Enums\MessageType;
use App\Models\Game;
use App\Models\GameMessage;
use App\Models\User;
use App\Services\GameBroadcastService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GameMessageService
{
    /**
     * Создаёт новое сообщение в игре с проверкой фазы
     *
     * @param int|null $gameId
     * @param int|null $userId
     * @param string $message
     * @param int|null $replyToUserId
     * @return GameMessage|null
     */
    public function createMessage(
        ?int $gameId,
        ?int $userId,
        string $message,
        MessageType $type = MessageType::CHAT,
        ?int $replyToUserId = null
    ): ?GameMessage {
        return GameMessage::create([
            'game_id' => $gameId,
            'user_id' => $userId,
            'message' => $message,
            'type' => $type,
            'reply_to' => $replyToUserId
        ]);
    }

    /**
     * Создаёт новое сообщение в игре с проверкой фазы
     *
     * @param int|null $gameId
     * @param int|null $userId
     * @param string $message
     * @param MessageType $type
     * @param int|null $replyToUserId
     * @return GameMessage|null
     */
    public function createGameMessage(
        Game $game,
        ?int $userId,
        string $message,
        MessageType $type = MessageType::CHAT,
        ?int $replyToUserId = null,
        bool $isPrivate = false
    ): ?GameMessage {
        if ($type === MessageType::CHAT && !$this->canSendChatMessage($game->phase, false)) {
            Log::info("Chat message blocked due to phase restrictions", [
                'game_id' => $game->id,
                'phase' => $game->phase
            ]);
            return null;
        }

        // Создаём сообщение
        return GameMessage::create([
            'game_id' => $game->id,
            'user_id' => $userId,
            'message' => $message,
            'type' => $type,
            'phase' => $game->phase,
            'is_private' => $isPrivate,
            'reply_to' => $replyToUserId
        ]);
    }

    /**
     * Создаёт системное сообщение
     *
     * @param int $gameId
     * @param string $message
     * @param GamePhase|null $phase
     * @param bool $isPrivate
     * @param int|null $replyToUserId
     * @return GameMessage|null
     */
    public function createSystemMessage(Game $game, string $message, bool $isPrivate = false, ?int $replyToUserId = null): ?GameMessage
    {
        return $this->createGameMessage(
            game: $game,
            userId: null,
            message: $message,
            type: MessageType::SYSTEM,
            replyToUserId: $replyToUserId,
            isPrivate: $isPrivate
        );
    }

    /**
     * Создаёт сообщение действия
     *
     * @param int $gameId
     * @param string $message
     * @return GameMessage|null
     */
    public function createActionMessage(Game $game, string $message): ?GameMessage
    {        
        return $this->createGameMessage(
            game: $game,
            userId: null,
            message: $message,
            type: MessageType::ACTION,
            replyToUserId: null
        );
    }

    public function sendSystemMessage(Game $game, string $message, bool $isPrivate = false, ?int $replyToUserId = null): ?GameMessage
    {
        try {
            $systemMessage = $this->createSystemMessage(
                game: $game,
                message: $message,
                isPrivate: $isPrivate,
                replyToUserId: $replyToUserId
            );

            if ($systemMessage) {
                $systemMessage->load('game', 'user');
                app(GameBroadcastService::class)->broadcastGameMessage($systemMessage);
            }

            return $systemMessage;
        } catch (\Exception $e) {
            Log::warning("Failed to send system message", [
                'error' => $e->getMessage(),
                'game_id' => $game->id,
                'message' => $message
            ]);
            return null;
        }
    }

    public function sendLobbyMessage(User $user, string $message, MessageType $type, bool $isPrivate = false, ?int $replyToUserId = null): ?GameMessage
    {
        // Создаем сообщение лобби (без привязки к конкретной игре)
        $lobbyMessage = $this->createLobbyMessage($message, $type, userId: $user->id, isPrivate: $isPrivate, replyToUserId: $replyToUserId);

        if ($lobbyMessage) {
            app(GameBroadcastService::class)->broadcastGameMessage($lobbyMessage);
        }

        return $lobbyMessage;
    }

    /**
     * Создаёт лобби сообщение
     *
     * @param string $message
     * @param int|null $userId
     * @return GameMessage|null
     */
    public function createLobbyMessage(string $message, MessageType $type, ?int $userId = null, bool $isPrivate = false, ?int $replyToUserId = null): ?GameMessage
    {
        return GameMessage::create([
            'user_id' => $userId,
            'message' => $message,
            'type' => $type,
            'is_private' => $isPrivate,
            'reply_to' => $replyToUserId
        ]);
    }

    /**
     * Проверяет, можно ли отправить сообщение в чат в текущей фазе
     *
     * @param GamePhase $phase
     * @param bool $isPrivate
     * @return bool
     */
    private function canSendChatMessage(GamePhase|null $phase, bool $isPrivate): bool
    {
        // Приватные сообщения можно отправлять всегда
        if ($isPrivate) {
            return true;
        }

        // Общий чат заблокирован ночью
        if ($phase === GamePhase::NIGHT) {
            return false;
        }

        // В остальные фазы (день, вечер, лобби) можно писать
        return true;
    }

    /**
     * Отправляет сообщение в игру
     *
     * @param Game $game
     * @param User $user
     * @param string $message
     * @param MessageType $type
     * @param int|null $replyToUserId
     * @param bool|null $isPrivate
     * @return GameMessage|null
     */
    public function sendGameMessage(Game $game, User $user, string $message, MessageType $type, ?int $replyToUserId = null, ?bool $isPrivate = false): ?GameMessage
    {
        $gameMessage = $this->createGameMessage($game, $user->id, $message, $type, $replyToUserId, $isPrivate);

        if ($gameMessage) {
            $gameMessage->setRelation('game', $game);
            $gameMessage->setRelation('user', $user);
            app(GameBroadcastService::class)->broadcastGameMessage($gameMessage);
        }

        return $gameMessage;
    }
}
