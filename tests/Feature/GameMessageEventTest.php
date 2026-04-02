<?php

namespace Tests\Feature;

use App\Enums\GameEventStatus;
use App\Enums\GameEventType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\MessageType;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GameMessage;
use App\Models\GamePlayer;
use App\Models\User;
use App\Services\GameEventService;
use App\Services\GameService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GameMessageEventTest extends TestCase
{
    use RefreshDatabase;

    private Game $game;
    private User $user;
    private GamePlayer $player;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::DAY,
            'day_number' => 1,
        ]);
        $this->player = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->user->id,
            'is_alive' => true,
        ]);
    }

    #[Test]
    public function it_creates_message_event_when_sending_message()
    {
        $gameService = app(GameService::class);

        $event = $gameService->sendMessage($this->game, $this->user, 'Test message');

        $this->assertInstanceOf(GameEvent::class, $event);
        $this->assertEquals(GameEventType::MESSAGE, $event->event_type);
        $this->assertEquals($this->game->id, $event->game_id);
        $this->assertEquals($this->player->id, $event->player_id);
        $this->assertEquals(GamePhase::DAY, $event->phase);
        $this->assertEquals(1, $event->day_number);
        $this->assertEquals(GameEventStatus::PENDING, $event->status);
        $this->assertEquals('Test message', $event->payload['message']);
        $this->assertFalse($event->payload['is_private']);
    }

    #[Test]
    public function it_creates_private_message_event()
    {
        $targetUser = User::factory()->create();
        $gameService = app(GameService::class);

        $event = $gameService->sendMessage(
            $this->game,
            $this->user,
            'Private message',
            isPrivate: true,
            replyToUserId: $targetUser->id
        );

        $this->assertEquals('Private message', $event->payload['message']);
        $this->assertTrue($event->payload['is_private']);
        $this->assertEquals($targetUser->id, $event->payload['reply_to_user_id']);
    }

    #[Test]
    public function it_processes_message_event_and_creates_game_message()
    {
        // Создаём событие
        $eventService = app(GameEventService::class);
        $event = $eventService->createMessageEvent(
            game: $this->game,
            player: $this->player,
            message: 'Test message from event',
            isPrivate: false,
            replyToUserId: null
        );

        $this->assertEquals(GameEventStatus::PENDING, $event->status);

        $eventService->processEvent($this->game, $event);

        // Применяем событие
        $eventService->applyEvent($event);

        // Проверяем что сообщение создано
        $message = GameMessage::where('game_id', $this->game->id)
            ->where('user_id', $this->user->id)
            ->where('message', 'Test message from event')
            ->first();

        $this->assertNotNull($message);
        $this->assertEquals('chat', $message->type);
        $this->assertEquals(GamePhase::DAY, $message->phase);
        $this->assertFalse($message->is_private);

        // Проверяем что событие помечено как applied
        $event->refresh();
        $this->assertEquals(GameEventStatus::APPLIED, $event->status);
        $this->assertNotNull($event->applied_at);
    }

    #[Test]
    public function it_stores_player_name_in_event_payload()
    {
        $eventService = app(GameEventService::class);
        $event = $eventService->createMessageEvent(
            game: $this->game,
            player: $this->player,
            message: 'Test',
            type: MessageType::CHAT,
            replyToUserId: null
        );

        $this->assertEquals($this->user->name, $event->payload['player_name']);
    }

    #[Test]
    public function dead_player_cannot_create_message_event()
    {
        $this->player->update(['is_alive' => false]);
        $gameService = app(GameService::class);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Вы не можете отправлять сообщения');

        $gameService->sendMessage($this->game, $this->user, 'Test message');
    }

    #[Test]
    public function it_handles_multiple_message_events_in_order()
    {
        $eventService = app(GameEventService::class);

        // Создаём несколько событий
        $event1 = $eventService->createMessageEvent(
            game: $this->game,
            player: $this->player,
            message: 'First message',
            type: MessageType::CHAT,
            replyToUserId: null
        );

        sleep(1); // Убедимся что created_at разные

        $event2 = $eventService->createMessageEvent(
            game: $this->game,
            player: $this->player,
            message: 'Second message',
            type: MessageType::CHAT,
            replyToUserId: null
        );

        // Обрабатываем события
        $eventService->processEvent($this->game, $event1);
        $eventService->applyEvent($event1);

        $eventService->processEvent($this->game, $event2);
        $eventService->applyEvent($event2);

        // Проверяем что оба сообщения созданы
        $messages = GameMessage::where('game_id', $this->game->id)
            ->orderBy('created_at', 'asc')
            ->get();

        $this->assertCount(2, $messages);
        $this->assertEquals('First message', $messages[0]->message);
        $this->assertEquals('Second message', $messages[1]->message);
    }
}
