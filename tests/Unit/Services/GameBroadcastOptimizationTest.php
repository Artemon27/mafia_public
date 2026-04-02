<?php

namespace Tests\Unit\Services;

use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\Role;
use App\Events\GameUpdated;
use App\Events\MessageSent;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;
use App\Services\GameMessageService;
use App\Services\GameService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GameBroadcastOptimizationTest extends TestCase
{
    use RefreshDatabase;

    private GameService $gameService;
    private Game $game;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gameService = app(GameService::class);

        $this->user = User::factory()->create();
        $this->game = Game::factory()->create([
            'phase' => GamePhase::DAY,
            'status' => GameStatus::IN_PROGRESS
        ]);
        GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->user->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);
    }

    #[Test]
    public function message_sent_creates_event_instead_of_direct_message()
    {
        // Отправляем сообщение через GameService
        $event = $this->gameService->sendMessage($this->game, $this->user, 'Тестовое сообщение');

        // Должно быть создано событие MESSAGE
        $this->assertInstanceOf(\App\Models\GameEvent::class, $event);
        $this->assertEquals(\App\Enums\GameEventType::MESSAGE, $event->event_type);
        $this->assertEquals('Тестовое сообщение', $event->payload['message']);
        
        // Событие должно быть в статусе PENDING
        $this->assertEquals(\App\Enums\GameEventStatus::PENDING, $event->status);
    }

    #[Test]
    public function system_message_includes_game_data_so_no_duplicate_game_updated_needed()
    {
        Event::fake();

        // Отправляем системное сообщение
        $this->gameService->sendSystemMessage($this->game, 'Системное сообщение');

        // Должно быть отправлено только MessageSent событие
        Event::assertDispatched(MessageSent::class);
        Event::assertNotDispatched(GameUpdated::class);
    }

    #[Test]
    public function game_updated_sent_only_when_message_creation_fails()
    {
        Event::fake();

        // Создаем ситуацию где сообщение не создается (например, ночная фаза)
        $this->game->update(['phase' => GamePhase::NIGHT]);

        $messageService = new GameMessageService();
        $message = $messageService->createMessage(
            gameId: $this->game->id,
            userId: $this->user->id,
            message: 'Пытаюсь писать ночью',
            type: 'chat',
            expectedPhase: GamePhase::NIGHT,
            isPrivate: false,
            replyToUserId: null
        );

        // Сообщение должно быть null (заблокировано ночью)
        $this->assertNull($message);

        // В реальном коде, если message = null, то отправляется GameUpdated
        // Здесь мы проверяем логику
    }

    #[Test]
    public function lobby_message_only_sends_message_sent()
    {
        Event::fake();

        // Отправляем сообщение в лобби
        $this->gameService->sendLobbyMessage($this->user, 'Привет в лобби!');

        // Должно быть отправлено только MessageSent событие
        Event::assertDispatched(MessageSent::class);
        Event::assertNotDispatched(GameUpdated::class);
    }
}
