<?php

namespace Tests\Unit;

use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePlayer;
use App\Enums\GamePhase;
use App\Enums\GameEventType;
use App\Models\User;
use App\Services\GameService;
use App\Enums\GameStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class GameServiceTest extends TestCase
{
    use RefreshDatabase;

    private GameService $gameService;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gameService = app(GameService::class);
        $this->user = User::factory()->create();

        // Отключаем события для тестов
        Event::fake();
    }

    public function test_can_create_game()
    {
        $gameData = [
            'name' => 'Test Game',
            'game_type' => \App\Enums\GameType::CLASSIC,
            'max_players' => 8,
            'with_bots' => true
        ];

        $game = $this->gameService->createGame($gameData, $this->user);

        $this->assertInstanceOf(Game::class, $game);
        $this->assertEquals('Test Game', $game->name);
        $this->assertEquals(8, $game->max_players);
        $this->assertEquals($this->user->id, $game->creator_id);
        $this->assertEquals(GameStatus::WAITING, $game->status);
        $this->assertTrue($game->with_bots);

        // Проверяем, что создатель автоматически добавлен в игру
        $this->assertEquals(1, $game->players()->count());
        $this->assertTrue($game->players()->where('user_id', $this->user->id)->exists());
    }

    public function test_can_join_game()
    {
        $game = Game::factory()->create(['status' => 'waiting', 'max_players' => 8, 'current_players' => 1]);
        $newUser = User::factory()->create();

        $player = $this->gameService->joinGame($game, $newUser);

        $this->assertInstanceOf(GamePlayer::class, $player);
        $this->assertEquals($game->id, $player->game_id);
        $this->assertEquals($newUser->id, $player->user_id);
        $this->assertTrue($player->is_alive);
        $this->assertFalse($player->is_bot);
    }

    public function test_cannot_join_full_game()
    {
        $game = Game::factory()->create([
            'status' => 'waiting',
            'max_players' => 4,
            'current_players' => 4
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Игра заполнена');

        $this->gameService->joinGame($game, $this->user);
    }

    public function test_cannot_join_started_game()
    {
        $game = Game::factory()->create(['status' => GameStatus::IN_PROGRESS]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Нельзя присоединиться к игре, которая уже началась');

        $this->gameService->joinGame($game, $this->user);
    }

    public function test_cannot_join_same_game_twice()
    {
        $game = Game::factory()->create(['status' => 'waiting', 'max_players' => 8, 'current_players' => 0]);

        // Создаем игрока вручную, привязываем к созданной игре и пользователю
        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $this->user->id
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Вы уже в этой игре');

        $this->gameService->joinGame($game, $this->user);
    }

    public function test_can_start_game_with_enough_players()
    {
        $game = Game::factory()->create(['status' => 'waiting', 'current_players' => 0]);

        // Создаем 4 игроков для этой игры
        for ($i = 0; $i < 4; $i++) {
            $user = User::factory()->create();
            GamePlayer::factory()->create([
                'game_id' => $game->id,
                'user_id' => $user->id
            ]);
        }
        $game->update(['current_players' => 4]);

        $this->gameService->startGame($game);

        $game->refresh();
        $this->assertEquals(GameStatus::IN_PROGRESS, $game->status);
        $this->assertEquals(GamePhase::NIGHT, $game->phase);
        $this->assertEquals(1, $game->day_number);
        $this->assertNotNull($game->started_at);
        $this->assertNotNull($game->phase_started_at);

        // Проверяем, что роли назначены
        $players = $game->players;
        foreach ($players as $player) {
            $this->assertNotNull($player->role);
            $this->assertContains($player->role, [\App\Enums\Role::CITIZEN, \App\Enums\Role::MAFIA, \App\Enums\Role::MANIAC]);
        }
    }

    public function test_cannot_start_game_with_insufficient_players()
    {
        $game = Game::factory()->create(['status' => 'waiting', 'current_players' => 2]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Минимум 4 игрока для начала игры');

        $this->gameService->startGame($game);
    }

    public function test_cannot_start_already_started_game()
    {
        $game = Game::factory()->create(['status' => GameStatus::IN_PROGRESS]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Игра уже запущена');

        $this->gameService->startGame($game);
    }

    public function test_can_send_message()
    {
        $game = Game::factory()->create(['status' => GameStatus::IN_PROGRESS, 'phase' => 'day']);
        $player = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $this->user->id,
            'is_alive' => true
        ]);

        $event = $this->gameService->sendMessage($game, $this->user, 'Test message');

        $this->assertInstanceOf(GameEvent::class, $event);
        $this->assertEquals($game->id, $event->game_id);
        $this->assertEquals($player->id, $event->player_id);
        $this->assertEquals(GameEventType::MESSAGE, $event->event_type);
        $this->assertEquals(GamePhase::DAY, $event->phase);
        $this->assertEquals('Test message', $event->payload['message']);
    }

    public function test_dead_player_cannot_send_message()
    {
        $game = Game::factory()->create(['status' => GameStatus::IN_PROGRESS]);
        $player = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $this->user->id,
            'is_alive' => false
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Вы не можете отправлять сообщения');

        $this->gameService->sendMessage($game, $this->user, 'Test message');
    }

    public function test_role_assignment_distribution()
    {
        $game = Game::factory()->create(['status' => 'waiting', 'current_players' => 0]);

        // Создаем 8 игроков для этой игры
        for ($i = 0; $i < 8; $i++) {
            $user = User::factory()->create();
            GamePlayer::factory()->create([
                'game_id' => $game->id,
                'user_id' => $user->id
            ]);
        }
        $game->update(['current_players' => 8]);

        $this->gameService->startGame($game);

        $players = $game->players;
        $roleCount = [
            'citizen' => $players->where('role', 'citizen')->count(),
            'mafia' => $players->where('role', 'mafia')->count(),
            'maniac' => $players->where('role', 'maniac')->count(),
            'doctor' => $players->where('role', 'doctor')->count(),
            'komissar' => $players->where('role', 'komissar')->count()
        ];

        // Проверяем правильное распределение ролей для 8 игроков
        $this->assertEquals(2, $roleCount['mafia']); // max(1, floor(8/4)) = 2
        $this->assertEquals(1, $roleCount['maniac']); // 8 >= 6, так что 1
        $this->assertEquals(1, $roleCount['doctor']); // 8 >= 8, так что 1
        $this->assertEquals(1, $roleCount['komissar']); // 8 >= 8, так что 1
        $this->assertEquals(3, $roleCount['citizen']); // 8 - 2 - 1 - 1 - 1 = 3
    }
}
