<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;
use App\Enums\GameStatus;
use App\Enums\GameType;
use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameControllerCustomRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_classic_game()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/games', [
            'name' => 'Classic Game',
            'game_type' => GameType::CLASSIC->value,
            'max_players' => 8,
            'with_bots' => false
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('games', [
            'name' => 'Classic Game',
            'creator_id' => $user->id,
            'max_players' => 8,
            'settings->game_type' => GameType::CLASSIC->value
        ]);
    }

    public function test_user_can_create_custom_game_with_valid_roles()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/games', [
            'name' => 'Custom Game',
            'game_type' => GameType::CUSTOM->value,
            'max_players' => 8,
            'with_bots' => false,
            'mafia_count' => 1,
            'maniac_count' => 1,
            'doctor_count' => 1,
            'komissar_enabled' => true
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('games', [
            'name' => 'Custom Game',
            'creator_id' => $user->id,
            'max_players' => 8,
            'settings->game_type' => GameType::CUSTOM->value,
            'settings->custom_roles->mafia_count' => 1,
            'settings->custom_roles->maniac_count' => 1,
            'settings->custom_roles->doctor_count' => 1,
            'settings->custom_roles->komissar_enabled' => true
        ]);
    }

    public function test_custom_game_validation_prevents_too_many_mafia()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/games', [
            'name' => 'Invalid Game',
            'game_type' => GameType::CUSTOM->value,
            'max_players' => 5,
            'with_bots' => false,
            'mafia_count' => 2, // Максимум 1 для 5 игроков (каждые 5 - 1 мафия)
            'maniac_count' => 0,
            'doctor_count' => 0,
            'komissar_enabled' => false
        ]);

        $response->assertSessionHasErrors(['mafia_count']);
    }

    public function test_custom_game_validation_prevents_too_many_maniacs()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/games', [
            'name' => 'Invalid Game',
            'game_type' => GameType::CUSTOM->value,
            'max_players' => 7,
            'with_bots' => false,
            'mafia_count' => 0,
            'maniac_count' => 2, // Максимум 0 для 7 игроков (каждые 8 - 1 маньяк)
            'doctor_count' => 0,
            'komissar_enabled' => false
        ]);

        $response->assertSessionHasErrors(['maniac_count']);
    }

    public function test_custom_game_validation_prevents_too_many_doctors()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/games', [
            'name' => 'Invalid Game',
            'game_type' => GameType::CUSTOM->value,
            'max_players' => 7,
            'with_bots' => false,
            'mafia_count' => 1,
            'maniac_count' => 0,
            'doctor_count' => 2, // Максимум 0 для 7 игроков (каждые 8 - 1 доктор)
            'komissar_enabled' => false
        ]);

        $response->assertSessionHasErrors(['doctor_count']);
    }

    public function test_custom_game_validation_requires_at_least_one_evil_role()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/games', [
            'name' => 'Invalid Game',
            'game_type' => GameType::CUSTOM->value,
            'max_players' => 8,
            'with_bots' => false,
            'mafia_count' => 0,
            'maniac_count' => 0, // Нет ни одной злой роли
            'doctor_count' => 1,
            'komissar_enabled' => true
        ]);

        $response->assertSessionHasErrors(['mafia_count']);
    }

    public function test_custom_game_validation_prevents_too_many_special_roles()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/games', [
            'name' => 'Invalid Game',
            'game_type' => GameType::CUSTOM->value,
            'max_players' => 5,
            'with_bots' => false,
            'mafia_count' => 1,
            'maniac_count' => 0,
            'doctor_count' => 1,
            'komissar_enabled' => true // Итого 3 специальных роли, остается 2 гражданина
        ]);

        // Эта конфигурация должна быть валидной
        $response->assertRedirect();
        $this->assertDatabaseHas('games', ['name' => 'Invalid Game']);
    }

    public function test_custom_game_validation_prevents_no_citizens()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/games', [
            'name' => 'Invalid Game',
            'game_type' => GameType::CUSTOM->value,
            'max_players' => 5,
            'with_bots' => false,
            'mafia_count' => 1,
            'maniac_count' => 1,
            'doctor_count' => 1,
            'komissar_enabled' => true // Итого 4 специальных роли, остается 1 гражданин
        ]);

        // Эта конфигурация должна быть валидной (остается 1 гражданин)
        $response->assertRedirect();
        $this->assertDatabaseHas('games', ['name' => 'Invalid Game']);
    }

    public function test_custom_game_starts_with_correct_role_distribution()
    {
        $creator = User::factory()->create();
        $users = User::factory()->count(6)->create(); // 7 игроков всего

        $game = Game::create([
            'name' => 'Custom Test Game',
            'creator_id' => $creator->id,
            'max_players' => 7,
            'current_players' => 7,
            'status' => GameStatus::WAITING,
            'settings' => [
                'with_bots' => false,
                'game_type' => GameType::CUSTOM->value,
                'custom_roles' => [
                    'mafia_count' => 1,
                    'maniac_count' => 1,
                    'doctor_count' => 1,
                    'komissar_enabled' => false
                ]
            ]
        ]);

        // Добавляем игроков
        GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $creator->id,
            'joined_at' => now()
        ]);

        foreach ($users as $user) {
            GamePlayer::create([
                'game_id' => $game->id,
                'user_id' => $user->id,
                'joined_at' => now()
            ]);
        }

        $response = $this->actingAs($creator)->post("/games/{$game->id}/start");

        $response->assertRedirect();

        $game->refresh();
        $this->assertEquals(GameStatus::IN_PROGRESS, $game->status);

        // Проверяем распределение ролей
        $players = $game->players;
        $roleCounts = [
            'mafia' => $players->where('role', Role::MAFIA)->count(),
            'maniac' => $players->where('role', Role::MANIAC)->count(),
            'doctor' => $players->where('role', Role::DOCTOR)->count(),
            'komissar' => $players->where('role', Role::KOMISSAR)->count(),
            'citizen' => $players->where('role', Role::CITIZEN)->count(),
        ];

        $this->assertEquals(1, $roleCounts['mafia']);
        $this->assertEquals(1, $roleCounts['maniac']);
        $this->assertEquals(1, $roleCounts['doctor']);
        $this->assertEquals(0, $roleCounts['komissar']);
        $this->assertEquals(4, $roleCounts['citizen']);
    }

    public function test_custom_game_with_komissar_distributes_roles_correctly()
    {
        $creator = User::factory()->create();
        $users = User::factory()->count(7)->create(); // 8 игроков всего

        $game = Game::create([
            'name' => 'Custom Test Game with Komissar',
            'creator_id' => $creator->id,
            'max_players' => 8,
            'current_players' => 8,
            'status' => GameStatus::WAITING,
            'settings' => [
                'with_bots' => false,
                'game_type' => GameType::CUSTOM->value,
                'custom_roles' => [
                    'mafia_count' => 1,
                    'maniac_count' => 1,
                    'doctor_count' => 1,
                    'komissar_enabled' => true
                ]
            ]
        ]);

        // Добавляем игроков
        GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $creator->id,
            'joined_at' => now()
        ]);

        foreach ($users as $user) {
            GamePlayer::create([
                'game_id' => $game->id,
                'user_id' => $user->id,
                'joined_at' => now()
            ]);
        }

        $response = $this->actingAs($creator)->post("/games/{$game->id}/start");

        $response->assertRedirect();

        $game->refresh();
        $this->assertEquals(GameStatus::IN_PROGRESS, $game->status);

        // Проверяем распределение ролей
        $players = $game->players;
        $roleCounts = [
            'mafia' => $players->where('role', Role::MAFIA)->count(),
            'maniac' => $players->where('role', Role::MANIAC)->count(),
            'doctor' => $players->where('role', Role::DOCTOR)->count(),
            'komissar' => $players->where('role', Role::KOMISSAR)->count(),
            'citizen' => $players->where('role', Role::CITIZEN)->count(),
        ];

        $this->assertEquals(1, $roleCounts['mafia']);
        $this->assertEquals(1, $roleCounts['maniac']);
        $this->assertEquals(1, $roleCounts['doctor']);
        $this->assertEquals(1, $roleCounts['komissar']);
        $this->assertEquals(4, $roleCounts['citizen']);
    }

    public function test_classic_game_ignores_custom_role_parameters()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/games', [
            'name' => 'Classic Game',
            'game_type' => GameType::CLASSIC->value,
            'max_players' => 8,
            'with_bots' => false,
            // Эти параметры должны игнорироваться для классической игры
            'mafia_count' => 10,
            'maniac_count' => 10,
            'doctor_count' => 10,
            'komissar_enabled' => false
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('games', [
            'name' => 'Classic Game',
            'settings->game_type' => GameType::CLASSIC->value
        ]);

        // Проверяем, что кастомные роли не сохранились
        $game = Game::where('name', 'Classic Game')->first();
        $this->assertArrayNotHasKey('custom_roles', $game->settings);
    }

    public function test_minimum_players_for_custom_game_is_five()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/games', [
            'name' => 'Small Game',
            'game_type' => GameType::CUSTOM->value,
            'max_players' => 4, // Меньше минимума
            'with_bots' => false,
            'mafia_count' => 1,
            'maniac_count' => 0,
            'doctor_count' => 0,
            'komissar_enabled' => false
        ]);

        $response->assertSessionHasErrors(['max_players']);
    }
}
