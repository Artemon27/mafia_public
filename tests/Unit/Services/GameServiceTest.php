<?php

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Models\User;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameMessage;
use App\Enums\MessageType;
use App\Enums\Role;
use App\Services\GameMessageService;
use App\Services\GameService;
use App\Enums\ActionType;
use App\Enums\GameStatus;
use App\Enums\GamePhase;

class GameServiceTest extends TestCase
{
    private GameService $gameService;
    private GameMessageService $messageService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gameService = app(GameService::class);
        $this->messageService = app(GameMessageService::class);
    }

    public function test_can_send_lobby_message()
    {
        $user = User::factory()->create();

        $message = $this->messageService->sendLobbyMessage($user, 'Test lobby message', MessageType::LOBBY);

        $this->assertInstanceOf(GameMessage::class, $message);
        $this->assertEquals('Test lobby message', $message->message);
        $this->assertNull($message->game_id);
        $this->assertEquals($user->id, $message->user_id);
    }

    public function test_eliminate_player_sends_death_and_role_statistics()
    {
        // Создаем игру с несколькими игроками
        $creator = User::factory()->create();
        $game = Game::factory()->create(['creator_id' => $creator->id]);

        $users = User::factory()->count(4)->create();
        $players = [];

        foreach ($users as $index => $user) {
            $role = match($index) {
                0 => Role::MAFIA,
                1 => Role::CITIZEN,
                2 => Role::DOCTOR,
                3 => Role::CITIZEN,
            };

            $players[] = GamePlayer::factory()->create([
                'game_id' => $game->id,
                'user_id' => $user->id,
                'role' => $role,
                'is_alive' => true,
            ]);
        }

        $victimPlayer = $players[0]; // Мафиози

        // Тестируем убийство
        $this->gameService->eliminatePlayer($game, $victimPlayer, ActionType::EXECUTE);

        // Проверяем что игрок мертв
        $victimPlayer->refresh();
        $this->assertFalse($victimPlayer->is_alive);

        // Проверяем что создались системные сообщения
        $messages = $game->messages()->where('type', 'system')->get();

        // Должно быть минимум 2 сообщения: о смерти и о статистике ролей
        $this->assertGreaterThanOrEqual(2, $messages->count());

        // Проверяем что есть сообщение о смерти
        $deathMessage = $messages->firstWhere('message', 'LIKE', '%был казнен%');
        $this->assertNotNull($deathMessage);

        // Проверяем что есть сообщение о статистике
        $statsMessage = $messages->firstWhere('message', 'LIKE', '%Осталось в игре%');
        $this->assertNotNull($statsMessage);
    }

    public function test_get_role_statistics()
    {
        $creator = User::factory()->create();
        $game = Game::factory()->create(['creator_id' => $creator->id]);

        $users = User::factory()->count(5)->create();

        // Создаем игроков с разными ролями
        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $users[0]->id,
            'role' => Role::MAFIA,
            'is_alive' => true,
        ]);

        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $users[1]->id,
            'role' => Role::CITIZEN,
            'is_alive' => true,
        ]);

        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $users[2]->id,
            'role' => Role::CITIZEN,
            'is_alive' => true,
        ]);

        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $users[3]->id,
            'role' => Role::DOCTOR,
            'is_alive' => true,
        ]);

        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $users[4]->id,
            'role' => Role::CITIZEN,
            'is_alive' => false, // Мертвый игрок
        ]);

        $stats = $this->gameService->getRoleStatistics($game);

        $this->assertIsArray($stats);
        $this->assertContains('Мафиози: 1', $stats);
        $this->assertContains('Граждан: 2', $stats);
        $this->assertContains('Доктор: 1', $stats);

        // Мертвый гражданин не должен учитываться
        $this->assertNotContains('Граждан: 3', $stats);
    }

        public function test_game_start_logic_is_consistent_for_manual_and_auto_start()
    {
        // Тест автозапуска с выбором ролей (используем addBotToGame с autoStart=true)
        $game = Game::factory()->create([
            'max_players' => 4,
            'current_players' => 3,
            'choose_role' => true,
            'status' => GameStatus::WAITING,
            'with_bots' => true
        ]);

        // Добавляем игроков
        GamePlayer::factory()->count(3)->create(['game_id' => $game->id]);

        $gameService = app(GameService::class);

        // Добавляем бота с автозапуском
        $gameService->addBotToGame($game, true);

        $game->refresh();
        $this->assertEquals(GameStatus::IN_PROGRESS, $game->status);
        $this->assertEquals(GamePhase::ROLE_SELECTION, $game->phase);
        $this->assertArrayHasKey('available_roles', $game->settings);

        // Тест ручного запуска для сравнения
        $game2 = Game::factory()->create([
            'max_players' => 4,
            'current_players' => 4,
            'choose_role' => true,
            'status' => GameStatus::WAITING
        ]);

        GamePlayer::factory()->count(4)->create(['game_id' => $game2->id]);

        $gameService->startGame($game2);

        $game2->refresh();
        $this->assertEquals(GameStatus::IN_PROGRESS, $game2->status);
        $this->assertEquals(GamePhase::ROLE_SELECTION, $game2->phase);
        $this->assertArrayHasKey('available_roles', $game2->settings);
    }

        public function test_game_start_without_choose_role_works_for_both_manual_and_auto_start()
    {
        // Тест автозапуска без выбора ролей (используем addBotToGame с autoStart=true)
        $game = Game::factory()->create([
            'max_players' => 4,
            'current_players' => 3,
            'choose_role' => false,
            'status' => GameStatus::WAITING,
            'with_bots' => true
        ]);

        // Добавляем игроков
        GamePlayer::factory()->count(3)->create(['game_id' => $game->id]);

        $gameService = app(GameService::class);

        // Добавляем бота с автозапуском
        $gameService->addBotToGame($game, true);

        $game->refresh();
        $this->assertEquals(GameStatus::IN_PROGRESS, $game->status);
        $this->assertEquals(GamePhase::NIGHT, $game->phase);

        // Проверяем, что роли назначены
        $players = $game->players()->get();
        foreach ($players as $player) {
            $this->assertNotNull($player->role);
            $this->assertNotNull($player->start_role);
        }
    }
}
