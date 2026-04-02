<?php

namespace Tests\Unit;

use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;
use App\Services\GameService;
use App\Enums\GameStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameTest extends TestCase
{
    use RefreshDatabase;

    public function test_game_can_be_created()
    {
        $user = User::factory()->create();

        $game =         Game::create([
            'name' => 'Test Game',
            'creator_id' => $user->id,
            'max_players' => 8,
            'current_players' => 1,
            'status' => 'waiting'
        ]);

        $this->assertDatabaseHas('games', [
            'name' => 'Test Game',
            'creator_id' => $user->id,
            'status' => 'waiting'
        ]);
    }

    public function test_game_can_start_with_minimum_players()
    {
        $game = Game::factory()->create([
            'current_players' => 4,
            'max_players' => 8,
            'status' => 'waiting'
        ]);

        $this->assertTrue($game->canStart());
    }

    public function test_game_cannot_start_with_insufficient_players()
    {
        $game = Game::factory()->create([
            'current_players' => 3,
            'max_players' => 8,
            'status' => 'waiting'
        ]);

        $this->assertFalse($game->canStart());
    }

    public function test_game_cannot_start_when_already_in_progress()
    {
        $game = Game::factory()->create([
            'current_players' => 8,
            'max_players' => 8,
            'status' => GameStatus::IN_PROGRESS
        ]);

        $this->assertFalse($game->canStart());
    }

    public function test_roles_are_assigned_correctly()
    {
        $game = Game::factory()->create();
        $users = User::factory()->count(8)->create();

        foreach ($users as $user) {
            GamePlayer::create([
                'game_id' => $game->id,
                'user_id' => $user->id,
                'joined_at' => now()
            ]);
        }

        $gameService = app(GameService::class);
        $gameService->assignRoles($game);

        $players = $game->players()->get();
        $roles = $players->pluck('role')->map(fn($role) => $role->value)->countBy();

        // Проверяем, что все роли назначены
        $this->assertEquals(8, $players->count());

        // Проверяем новую логику распределения ролей (с доктором и комиссаром)
        // При 8 игроках: 2 мафии, 1 маньяк, 1 доктор, 1 комиссар, 3 гражданина
        $this->assertEquals(2, $roles->get('mafia', 0));
        $this->assertEquals(1, $roles->get('maniac', 0));
        $this->assertEquals(1, $roles->get('doctor', 0));
        $this->assertEquals(1, $roles->get('komissar', 0));
        $this->assertEquals(3, $roles->get('citizen', 0));
    }

    public function test_citizens_win_condition()
    {
        $game = Game::factory()->create();
        $users = User::factory()->count(3)->create();

        // Создаем игроков: 2 граждан, 1 мертвый мафиози
        $citizen1 = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $users[0]->id,
            'role' => 'citizen',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $citizen2 = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $users[1]->id,
            'role' => 'citizen',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $deadMafia = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $users[2]->id,
            'role' => 'mafia',
            'is_alive' => false,
            'joined_at' => now()
        ]);

        $winner = $game->checkWinConditions();
        $this->assertEquals('citizens', $winner);
    }

    public function test_mafia_win_condition()
    {
        $game = Game::factory()->create();
        $users = User::factory()->count(3)->create();

        // Создаем игроков: 1 гражданин, 2 мафиози
        $citizen = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $users[0]->id,
            'role' => 'citizen',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $mafia1 = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $users[1]->id,
            'role' => 'mafia',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $mafia2 = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $users[2]->id,
            'role' => 'mafia',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $winner = $game->checkWinConditions();
        $this->assertEquals('mafia', $winner);
    }

    public function test_maniac_win_condition()
    {
        $game = Game::factory()->create();
        $users = User::factory()->count(2)->create();

        // Создаем игроков: 1 маньяк, 1 мертвый гражданин
        $maniac = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $users[0]->id,
            'role' => 'maniac',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $deadCitizen = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $users[1]->id,
            'role' => 'citizen',
            'is_alive' => false,
            'joined_at' => now()
        ]);

        $winner = $game->checkWinConditions();
        $this->assertEquals('maniac', $winner);
    }

    public function test_game_continues_when_no_win_condition_met()
    {
        $game = Game::factory()->create();
        $users = User::factory()->count(4)->create();

        // Создаем игроков: 2 граждан, 1 мафиози, 1 маньяк
        GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $users[0]->id,
            'role' => 'citizen',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $users[1]->id,
            'role' => 'citizen',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $users[2]->id,
            'role' => 'mafia',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $users[3]->id,
            'role' => 'maniac',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $winner = $game->checkWinConditions();
        $this->assertNull($winner);
    }
}
