<?php

namespace Tests\Unit\Services;

use App\Events\MessageSent;
use App\Models\Game;
use App\Models\GameMessage;
use App\Models\GamePlayer;
use App\Models\User;
use App\Services\GameBroadcastService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class GameBroadcastPrivateMessagesTest extends TestCase
{
    use RefreshDatabase;

    private GameBroadcastService $broadcastService;
    private User $user1;
    private User $user2;
    private User $user3;
    private Game $game;

    protected function setUp(): void
    {
        parent::setUp();

        $this->broadcastService = app(GameBroadcastService::class);
        
        $this->user1 = User::factory()->create(['name' => 'User1']);
        $this->user2 = User::factory()->create(['name' => 'User2']);
        $this->user3 = User::factory()->create(['name' => 'User3']);
        
        $this->game = Game::factory()->create();
        
        // Добавляем игроков в игру
        GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->user1->id,
        ]);
        
        GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->user2->id,
        ]);
    }

    public function test_broadcasts_private_game_message_only_to_sender_and_recipient()
    {
        Event::fake();

        // Создаем приватное сообщение внутри игры
        $message = GameMessage::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->user1->id,
            'message' => 'Приватное игровое сообщение',
            'is_private' => true,
            'reply_to' => $this->user2->id,
        ]);

        $this->broadcastService->broadcastGameMessage($message);

        // Проверяем, что событие отправлено только двум пользователям
        Event::assertDispatched(MessageSent::class, 2);
        
        // Проверяем, что событие отправлено правильным пользователям
        Event::assertDispatched(MessageSent::class, function ($event) {
            return $event->user->id === $this->user1->id || $event->user->id === $this->user2->id;
        });
    }

    public function test_broadcasts_global_private_message_only_to_sender_and_recipient()
    {
        Event::fake();

        // Создаем глобальное приватное сообщение (game_id = null)
        $message = GameMessage::factory()->create([
            'game_id' => null,
            'user_id' => $this->user1->id,
            'message' => 'Глобальное приватное сообщение',
            'is_private' => true,
            'reply_to' => $this->user3->id, // user3 не в игре
        ]);

        $this->broadcastService->broadcastGameMessage($message);

        // Проверяем, что событие отправлено только двум пользователям
        Event::assertDispatched(MessageSent::class, 2);
        
        // Проверяем, что событие отправлено правильным пользователям
        Event::assertDispatched(MessageSent::class, function ($event) {
            return $event->user->id === $this->user1->id || $event->user->id === $this->user3->id;
        });
    }

    public function test_broadcasts_public_game_message_to_all_players()
    {
        Event::fake();

        // Создаем публичное игровое сообщение
        $message = GameMessage::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->user1->id,
            'message' => 'Публичное игровое сообщение',
            'is_private' => false,
            'reply_to' => null,
        ]);

        $this->broadcastService->broadcastGameMessage($message);

        // Проверяем, что событие отправлено всем игрокам (2 игрока)
        Event::assertDispatched(MessageSent::class, 2);
    }

    public function test_broadcasts_public_lobby_message_without_personalization()
    {
        Event::fake();

        // Создаем публичное сообщение лобби
        $message = GameMessage::factory()->create([
            'game_id' => null,
            'user_id' => $this->user1->id,
            'message' => 'Сообщение в лобби',
            'is_private' => false,
            'reply_to' => null,
        ]);

        $this->broadcastService->broadcastGameMessage($message);

        // Проверяем, что событие отправлено один раз без персонализации
        Event::assertDispatched(MessageSent::class, 1);
        
        // Проверяем, что событие отправлено без указания конкретного пользователя
        Event::assertDispatched(MessageSent::class, function ($event) {
            return $event->user === null;
        });
    }

    public function test_handles_private_message_with_missing_users()
    {
        Event::fake();

        // Создаем приватное сообщение с несуществующим получателем
        $message = GameMessage::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->user1->id,
            'message' => 'Сообщение несуществующему пользователю',
            'is_private' => true,
            'reply_to' => 99999, // Несуществующий пользователь
        ]);

        $this->broadcastService->broadcastGameMessage($message);

        // Проверяем, что событие отправлено только отправителю
        Event::assertDispatched(MessageSent::class, 1);
        
        Event::assertDispatched(MessageSent::class, function ($event) {
            return $event->user->id === $this->user1->id;
        });
    }
} 