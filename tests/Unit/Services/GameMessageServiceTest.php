<?php

namespace Tests\Unit\Services;

use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\MessageType;
use App\Enums\Role;
use App\Models\Game;
use App\Models\GameMessage;
use App\Models\GamePlayer;
use App\Models\User;
use App\Services\GameMessageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GameMessageServiceTest extends TestCase
{
    use RefreshDatabase;

    private GameMessageService $messageService;
    private Game $game;
    private User $user;
    private GamePlayer $player;

    protected function setUp(): void
    {
        parent::setUp();

        $this->messageService = app(GameMessageService::class);

        $this->user = User::factory()->create();
        $this->game = Game::factory()->create([
            'phase' => GamePhase::DAY,
            'status' => GameStatus::IN_PROGRESS
        ]);
        $this->player = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->user->id,
            'role' => Role::CITIZEN
        ]);
    }

    #[Test]
    public function it_creates_system_message()
    {
        $message = $this->messageService->createSystemMessage(
            game: $this->game,
            message: 'Тестовое системное сообщение'
        );

        $this->assertInstanceOf(GameMessage::class, $message);
        $this->assertEquals($this->game->id, $message->game_id);
        $this->assertNull($message->user_id);
        $this->assertEquals('Тестовое системное сообщение', $message->message);
        $this->assertEquals(MessageType::SYSTEM, $message->type);
        $this->assertEquals(GamePhase::DAY, $message->phase);
        $this->assertFalse($message->is_private);
        $this->assertNull($message->reply_to);
    }

    #[Test]
    public function it_creates_lobby_message()
    {
        $message = $this->messageService->createLobbyMessage(
            message: 'Привет в лобби!',
            type: MessageType::LOBBY,
            userId: $this->user->id,
            isPrivate: false,
            replyToUserId: null
        );

        $this->assertInstanceOf(GameMessage::class, $message);
        $this->assertNull($message->game_id);
        $this->assertEquals($this->user->id, $message->user_id);
        $this->assertEquals('Привет в лобби!', $message->message);
        $this->assertEquals(MessageType::LOBBY, $message->type);
        $this->assertNull($message->phase);
        $this->assertFalse($message->is_private);
        $this->assertNull($message->reply_to);
    }

    #[Test]
    public function it_creates_private_message()
    {
        $targetUser = User::factory()->create();
        $targetPlayer = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $targetUser->id,
            'role' => Role::CITIZEN
        ]);

        $message = $this->messageService->createLobbyMessage(
            message: 'Приватное сообщение',
            type: MessageType::CHAT,
            userId: $this->user->id,
            isPrivate: true,
            replyToUserId: $targetUser->id
        );

        $this->assertInstanceOf(GameMessage::class, $message);
        $this->assertNull($message->game_id);
        $this->assertEquals($this->user->id, $message->user_id);
        $this->assertEquals('Приватное сообщение', $message->message);
        $this->assertEquals(MessageType::CHAT, $message->type);
        $this->assertNull($message->phase);
        $this->assertTrue($message->is_private);
        $this->assertEquals($targetUser->id, $message->reply_to);
    }

    #[Test]
    public function it_blocks_general_chat_during_night_phase()
    {
        $this->game->update(['phase' => GamePhase::NIGHT]);

        $message = $this->messageService->createMessage(
            gameId: $this->game->id,
            userId: $this->user->id,
            message: 'Пытаюсь писать ночью',
            type: MessageType::CHAT,
        );

        $this->assertNull($message);
    }

    #[Test]
    public function it_allows_private_messages_during_night_phase()
    {
        $this->game->update(['phase' => GamePhase::NIGHT]);
        $targetUser = User::factory()->create();

        $message = $this->messageService->createMessage(
            gameId: $this->game->id,
            userId: $this->user->id,
            message: 'Приватное сообщение ночью',
            type: MessageType::CHAT,
        );

        $this->assertInstanceOf(GameMessage::class, $message);
        $this->assertEquals('Приватное сообщение ночью', $message->message);
        $this->assertTrue($message->is_private);
    }

    #[Test]
    public function it_blocks_message_when_phase_changes()
    {
        // Стартуем транзакцию в тесте чтобы симулировать concurrent изменение фазы
        DB::beginTransaction();

        // Меняем фазу игры в процессе (симулируем изменение другим процессом)
        $this->game->update(['phase' => GamePhase::NIGHT]);

        // Пытаемся создать сообщение с ожидаемой фазой DAY
        $message = $this->messageService->createMessage(
            gameId: $this->game->id,
            userId: $this->user->id,
            message: 'Сообщение с устаревшей фазой',
            type: MessageType::CHAT,
        );

        DB::rollBack();

        $this->assertNull($message);
    }

    #[Test]
    public function it_allows_system_messages_in_any_phase()
    {
        $this->game->update(['phase' => GamePhase::NIGHT]);

        $message = $this->messageService->createSystemMessage(
            game: $this->game,
            message: 'Системное сообщение ночью'
        );

        $this->assertInstanceOf(GameMessage::class, $message);
        $this->assertEquals('Системное сообщение ночью', $message->message);
    }

    #[Test]
    public function it_creates_action_message()
    {
        $message = $this->messageService->createActionMessage(
            game: $this->game,
            message: 'Кто-то совершил действие'
        );

        $this->assertInstanceOf(GameMessage::class, $message);
        $this->assertEquals($this->game->id, $message->game_id);
        $this->assertNull($message->user_id);
        $this->assertEquals('Кто-то совершил действие', $message->message);
        $this->assertEquals(MessageType::ACTION, $message->type);
        // Сообщение создается с текущей фазой игры (DAY), а не ожидаемой (NIGHT)
        $this->assertEquals($this->game->phase, $message->phase);
        $this->assertFalse($message->is_private);
        $this->assertNull($message->reply_to);
    }
}
