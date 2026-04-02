<?php

namespace Tests\Unit\Services;

use App\Services\GameService;
use App\Models\Game;
use App\Models\User;
use App\Enums\GameStatus;
use App\Enums\GameType;
use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameServiceCustomRolesTest extends TestCase
{
    use RefreshDatabase;

    private GameService $gameService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gameService = app(GameService::class);
    }

    public function test_classic_role_distribution_works_correctly()
    {
        $roleDistribution = $this->gameService->calculateRoleDistribution(8, GameType::CLASSIC);

        $this->assertIsArray($roleDistribution);
        $this->assertArrayHasKey('mafia', $roleDistribution);
        $this->assertArrayHasKey('maniac', $roleDistribution);
        $this->assertArrayHasKey('doctor', $roleDistribution);
        $this->assertArrayHasKey('komissar', $roleDistribution);
        $this->assertArrayHasKey('citizen', $roleDistribution);
        $this->assertArrayHasKey('sergeant', $roleDistribution);

        // Для 8 игроков в классической игре должно быть:
        $this->assertEquals(2, $roleDistribution['mafia']); // floor(8/4) = 2
        $this->assertEquals(1, $roleDistribution['maniac']); // >= 6 игроков = 1
        $this->assertEquals(1, $roleDistribution['doctor']); // >= 8 игроков = 1
        $this->assertEquals(1, $roleDistribution['komissar']); // >= 8 игроков = 1
        $this->assertEquals(3, $roleDistribution['citizen']); // 8 - 2 - 1 - 1 - 1 = 3
        $this->assertEquals(0, $roleDistribution['sergeant']); // >= 15 игроков = 0
    }

    public function test_custom_role_distribution_works_correctly()
    {
        $customSettings = [
            'mafia_count' => 1,
            'maniac_count' => 1,
            'doctor_count' => 1,
            'komissar_enabled' => true,
            'sergeant_enabled' => false
        ];

        $roleDistribution = $this->gameService->calculateRoleDistribution(8, GameType::CUSTOM, $customSettings);

        $this->assertEquals(1, $roleDistribution['mafia']);
        $this->assertEquals(1, $roleDistribution['maniac']);
        $this->assertEquals(1, $roleDistribution['doctor']);
        $this->assertEquals(1, $roleDistribution['komissar']);
        $this->assertEquals(0, $roleDistribution['sergeant']); // >= 15 игроков = 0
        $this->assertEquals(4, $roleDistribution['citizen']); // 8 - 1 - 1 - 1 - 1 = 4
    }

    public function test_custom_role_distribution_without_komissar()
    {
        $customSettings = [
            'mafia_count' => 2,
            'maniac_count' => 0,
            'doctor_count' => 1,
            'komissar_enabled' => false,
            'sergeant_enabled' => false
        ];

        $roleDistribution = $this->gameService->calculateRoleDistribution(7, GameType::CUSTOM, $customSettings);

        $this->assertEquals(2, $roleDistribution['mafia']);
        $this->assertEquals(0, $roleDistribution['maniac']);
        $this->assertEquals(1, $roleDistribution['doctor']);
        $this->assertEquals(0, $roleDistribution['komissar']);
        $this->assertEquals(0, $roleDistribution['sergeant']); // >= 15 игроков = 0
        $this->assertEquals(4, $roleDistribution['citizen']); // 7 - 2 - 0 - 1 - 0 - 0 = 4
    }

    public function test_custom_role_distribution_fallback_to_classic()
    {
        // Тестируем случай, когда customSettings = null
        $roleDistribution = $this->gameService->calculateRoleDistribution(8, GameType::CUSTOM, null);

        // Должно вернуть то же самое, что и классическая игра
        $classicDistribution = $this->gameService->calculateRoleDistribution(8, GameType::CLASSIC);

        $this->assertEquals($classicDistribution, $roleDistribution);
    }

    public function test_create_classic_game_stores_correct_settings()
    {
        $user = User::factory()->create();

        $gameData = [
            'name' => 'Classic Test Game',
            'game_type' => GameType::CLASSIC,
            'choose_role' => false,
            'max_players' => 8,
            'with_bots' => true
        ];

        $game = $this->gameService->createGame($gameData, $user);

        $this->assertEquals('Classic Test Game', $game->name);
        $this->assertEquals(8, $game->max_players);
        $this->assertEquals($user->id, $game->creator_id);
        $this->assertEquals(1, $game->current_players); // Создатель автоматически добавляется
        $this->assertEquals(GameStatus::WAITING, $game->status);

        $this->assertEquals(GameType::CLASSIC, $game->game_type);
        $this->assertTrue($game->with_bots);
        $this->assertNull($game->settings);
    }

    public function test_create_custom_game_stores_correct_settings()
    {
        $user = User::factory()->create();

        $gameData = [
            'name' => 'Custom Test Game',
            'game_type' => GameType::CUSTOM,
            'choose_role' => false,
            'max_players' => 8,
            'with_bots' => false,
            'mafia_count' => 1,
            'maniac_count' => 1,
            'doctor_count' => 1,
            'komissar_enabled' => true,
            'sergeant_enabled' => false
        ];

        $game = $this->gameService->createGame($gameData, $user);

        $this->assertEquals('Custom Test Game', $game->name);
        $this->assertEquals(8, $game->max_players);
        $this->assertEquals($user->id, $game->creator_id);
        $this->assertEquals(1, $game->current_players);
        $this->assertEquals(GameStatus::WAITING, $game->status);

        $this->assertEquals(GameType::CUSTOM, $game->game_type);
        $this->assertFalse($game->with_bots);
        $this->assertArrayHasKey('custom_roles', $game->settings);

        $customRoles = $game->settings['custom_roles'];
        $this->assertEquals(1, $customRoles['mafia_count']);
        $this->assertEquals(1, $customRoles['maniac_count']);
        $this->assertEquals(1, $customRoles['doctor_count']);
        $this->assertTrue($customRoles['komissar_enabled']);
    }

    public function test_assign_roles_uses_classic_distribution_for_classic_game()
    {
        $user = User::factory()->create();
        $game = Game::create([
            'name' => 'Classic Game',
            'creator_id' => $user->id,
            'choose_role' => false,
            'max_players' => 8,
            'current_players' => 8,
            'total_players' => 8,
            'status' => GameStatus::WAITING,
            'game_type' => GameType::CLASSIC,
            'with_bots' => false,
            'settings' => null
        ]);

        // Создаем 8 игроков
        $users = User::factory()->count(7)->create();
        $allUsers = collect([$user])->merge($users);

        foreach ($allUsers as $gameUser) {
            $game->players()->create([
                'user_id' => $gameUser->id,
                'joined_at' => now()
            ]);
        }

        $this->gameService->assignRoles($game);

        $players = $game->players;
        $roleCounts = [
            'mafia' => $players->where('role', Role::MAFIA)->count(),
            'maniac' => $players->where('role', Role::MANIAC)->count(),
            'doctor' => $players->where('role', Role::DOCTOR)->count(),
            'komissar' => $players->where('role', Role::KOMISSAR)->count(),
            'citizen' => $players->where('role', Role::CITIZEN)->count(),
            'sergeant' => $players->where('role', Role::SERGEANT)->count(),
        ];

        // Для классической игры с 8 игроками
        $this->assertEquals(2, $roleCounts['mafia']);
        $this->assertEquals(1, $roleCounts['maniac']);
        $this->assertEquals(1, $roleCounts['doctor']);
        $this->assertEquals(1, $roleCounts['komissar']);
        $this->assertEquals(3, $roleCounts['citizen']);
        $this->assertEquals(0, $roleCounts['sergeant']); // >= 15 игроков = 0
    }

    public function test_assign_roles_uses_custom_distribution_for_custom_game()
    {
        $user = User::factory()->create();
        $game = Game::create([
            'name' => 'Custom Game',
            'creator_id' => $user->id,
            'choose_role' => false,
            'max_players' => 7,
            'current_players' => 7,
            'total_players' => 7,
            'status' => GameStatus::WAITING,
            'game_type' => GameType::CUSTOM,
            'with_bots' => false,
            'settings' => [
                'custom_roles' => [
                    'mafia_count' => 1,
                    'maniac_count' => 1,
                    'doctor_count' => 1,
                    'komissar_enabled' => false,
                    'sergeant_enabled' => false
                ]
            ]
        ]);

        // Создаем 7 игроков
        $users = User::factory()->count(6)->create();
        $allUsers = collect([$user])->merge($users);

        foreach ($allUsers as $gameUser) {
            $game->players()->create([
                'user_id' => $gameUser->id,
                'joined_at' => now()
            ]);
        }

        $this->gameService->assignRoles($game);

        $players = $game->players;
        $roleCounts = [
            'mafia' => $players->where('role', Role::MAFIA)->count(),
            'maniac' => $players->where('role', Role::MANIAC)->count(),
            'doctor' => $players->where('role', Role::DOCTOR)->count(),
            'komissar' => $players->where('role', Role::KOMISSAR)->count(),
            'citizen' => $players->where('role', Role::CITIZEN)->count(),
            'sergeant' => $players->where('role', Role::SERGEANT)->count(),
        ];

        // Для кастомной игры согласно настройкам
        $this->assertEquals(1, $roleCounts['mafia']);
        $this->assertEquals(1, $roleCounts['maniac']);
        $this->assertEquals(1, $roleCounts['doctor']);
        $this->assertEquals(0, $roleCounts['komissar']); // komissar_enabled = false
        $this->assertEquals(0, $roleCounts['sergeant']); // >= 15 игроков = 0
        $this->assertEquals(4, $roleCounts['citizen']); // 7 - 1 - 1 - 1 - 0 = 4
    }

    public function test_all_players_get_start_role_assigned()
    {
        $user = User::factory()->create();
        $game = Game::create([
            'name' => 'Test Game',
            'creator_id' => $user->id,
            'choose_role' => false,
            'max_players' => 5,
            'current_players' => 5,
            'total_players' => 5,
            'status' => GameStatus::WAITING,
            'game_type' => GameType::CUSTOM,
            'with_bots' => false,
            'settings' => [
                'custom_roles' => [
                    'mafia_count' => 1,
                    'maniac_count' => 1,
                    'doctor_count' => 0,
                    'komissar_enabled' => false,
                    'sergeant_enabled' => false
                ]
            ]
        ]);

        // Создаем 5 игроков
        $users = User::factory()->count(4)->create();
        $allUsers = collect([$user])->merge($users);

        foreach ($allUsers as $gameUser) {
            $game->players()->create([
                'user_id' => $gameUser->id,
                'joined_at' => now()
            ]);
        }

        $this->gameService->assignRoles($game);

        $players = $game->players;

        // Проверяем, что у всех игроков есть роли
        foreach ($players as $player) {
            $this->assertNotEquals(Role::UNASSIGNED, $player->role);
            $this->assertNotEquals(Role::UNASSIGNED, $player->start_role);
            $this->assertEquals($player->role, $player->start_role);
        }

        // Проверяем общее количество ролей
        $this->assertEquals(5, $players->count());
    }

    public function test_role_distribution_with_minimum_valid_configuration()
    {
        // Тестируем минимальную валидную конфигурацию: 5 игроков, 1 мафия, остальные граждане
        $customSettings = [
            'mafia_count' => 1,
            'maniac_count' => 0,
            'doctor_count' => 0,
            'komissar_enabled' => false,
            'sergeant_enabled' => false
        ];

        $roleDistribution = $this->gameService->calculateRoleDistribution(5, GameType::CUSTOM, $customSettings);

        $this->assertEquals(1, $roleDistribution['mafia']);
        $this->assertEquals(0, $roleDistribution['maniac']);
        $this->assertEquals(0, $roleDistribution['doctor']);
        $this->assertEquals(0, $roleDistribution['komissar']);
        $this->assertEquals(0, $roleDistribution['sergeant']); // >= 15 игроков = 0
        $this->assertEquals(4, $roleDistribution['citizen']); // 5 - 1 = 4
    }

    public function test_role_distribution_with_maximum_special_roles()
    {
        // Тестируем максимальное количество специальных ролей для 16 игроков
        $customSettings = [
            'mafia_count' => 3, // floor(16/5) = 3
            'maniac_count' => 2, // floor(16/8) = 2
            'doctor_count' => 2, // floor(16/8) = 2
            'komissar_enabled' => true, // 1
            'sergeant_enabled' => true // 1
        ];

        $roleDistribution = $this->gameService->calculateRoleDistribution(16, GameType::CUSTOM, $customSettings);

        $this->assertEquals(3, $roleDistribution['mafia']);
        $this->assertEquals(2, $roleDistribution['maniac']);
        $this->assertEquals(2, $roleDistribution['doctor']);
        $this->assertEquals(1, $roleDistribution['komissar']);
        $this->assertEquals(1, $roleDistribution['sergeant']); // >= 15 игроков = 0
        $this->assertEquals(7, $roleDistribution['citizen']); // 16 - 3 - 2 - 2 - 1 = 8
    }
}
