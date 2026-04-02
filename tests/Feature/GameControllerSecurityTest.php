<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;
use App\Enums\Role;
use App\Enums\GameStatus;
use App\Enums\GamePhase;
use App\Models\GameAction;
use App\Enums\ActionType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameControllerSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_hides_enemy_roles()
    {
        // Создаем игру в процессе
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
        ]);

        // Создаем игроков
        $citizen = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $mafia = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $deadPlayer = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MANIAC,
            'is_alive' => false
        ]);

        // Логинимся как гражданин
        $this->actingAs($citizen->user);

        $response = $this->get(route('game.show', $game));

        $response->assertStatus(200);

        // Проверяем что в переданных данных скрыты роли живых врагов
        $gameData = $response->viewData('page')['props']['game'];

        $citizenData = collect($gameData['players'])->firstWhere('id', $citizen->id);
        $mafiaData = collect($gameData['players'])->firstWhere('id', $mafia->id);
        $deadData = collect($gameData['players'])->firstWhere('id', $deadPlayer->id);

        // Гражданин не должен видеть роль живой мафии
        $this->assertEquals('unassigned', $mafiaData['role']);

        // Но должен видеть роль мёртвого игрока
        $this->assertEquals('maniac', $deadData['role']);
    }

    public function test_mafia_sees_other_mafia_in_show()
    {
        // Создаем игру в процессе
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
        ]);

        // Создаем игроков
        $mafia1 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $mafia2 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $citizen = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        // Логинимся как мафия
        $this->actingAs($mafia1->user);

        $response = $this->get(route('game.show', $game));

        $response->assertStatus(200);

        $gameData = $response->viewData('page')['props']['game'];

        $mafia1Data = collect($gameData['players'])->firstWhere('id', $mafia1->id);
        $mafia2Data = collect($gameData['players'])->firstWhere('id', $mafia2->id);
        $citizenData = collect($gameData['players'])->firstWhere('id', $citizen->id);

        // Мафия должна видеть других мафиози
        $this->assertEquals('mafia', $mafia1Data['role']);
        $this->assertEquals('mafia', $mafia2Data['role']);

        // Но не должна видеть живых граждан
        $this->assertEquals('unassigned', $citizenData['role']);
    }

    public function test_get_updates_hides_enemy_roles()
    {
        // Создаем игру с мафией
        $game = Game::factory()->create(['status' => GameStatus::IN_PROGRESS, 'phase' => 'day']);

        // Создаем пользователей
        $citizenUser = User::factory()->create();
        $mafiaUser = User::factory()->create();

        $citizen = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $citizenUser->id,
            'role' => 'citizen',
            'is_alive' => true
        ]);

        $mafia = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $mafiaUser->id,
            'role' => 'mafia',
            'is_alive' => true
        ]);

        // Обновляем счетчик игроков в игре
        $game->update(['current_players' => 2]);

        // Гражданин делает запрос
        $response = $this->actingAs($citizenUser)->get("/games/{$game->id}/updates");

        $response->assertOk();

        $responseData = $response->json();

        // Проверяем структуру ответа
        $this->assertArrayHasKey('game', $responseData, 'Response should have game key');

        $gameData = $responseData['game'];
        $this->assertArrayHasKey('players', $gameData, 'Game should have players key');

        $mafiaData = collect($gameData['players'])->firstWhere('id', $mafia->id);

        // Проверяем что игрок найден
        $this->assertNotNull($mafiaData, 'Mafia player not found in game data');

        // Роль мафии должна быть скрыта (null означает что роль скрыта)
        $this->assertNull($mafiaData['role']);
    }

    public function test_index_hides_all_roles()
    {
        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::WAITING,
        ]);

        $mafia = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $citizen = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $this->actingAs($citizen->user);

        $response = $this->get(route('game.lobby'));

        $response->assertStatus(200);

        $gamesData = $response->viewData('page')['props']['games'];
        $gameData = collect($gamesData)->firstWhere('id', $game->id);

        // В списке игр все роли должны быть скрыты
        foreach ($gameData['players'] as $player) {
            $this->assertEquals('unassigned', $player['role']);
        }
    }

    public function test_lobby_hides_all_roles()
    {
        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::WAITING,
        ]);

        $mafia = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('game.lobby'));

        $response->assertStatus(200);

        $gamesData = $response->viewData('page')['props']['games'];

        // В лобби все роли должны быть скрыты
        foreach ($gamesData as $gameData) {
            foreach ($gameData['players'] as $player) {
                $this->assertEquals('unassigned', $player['role']);
            }
        }
    }

    public function test_get_lobby_updates_hides_all_roles()
    {
        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::WAITING,
        ]);

        $mafia = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->getJson(route('game.lobby-updates'));

        $response->assertStatus(200);

        $gamesData = $response->json('games');

        // В обновлениях лобби все роли должны быть скрыты
        foreach ($gamesData as $gameData) {
            if (isset($gameData['players'])) {
                foreach ($gameData['players'] as $player) {
                    $this->assertEquals('unassigned', $player['role']);
                }
            }
        }
    }

    public function test_get_user_games_hides_all_roles()
    {
        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
        ]);

        $citizen = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $mafia = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $this->actingAs($citizen->user);

        $response = $this->getJson(route('game.user-games'));

        $response->assertStatus(200);

        $gamesData = $response->json('games');

        // В пользовательских играх все роли должны быть скрыты
        foreach ($gamesData as $gameData) {
            foreach ($gameData['players'] as $player) {
                $this->assertEquals('unassigned', $player['role']);
            }
        }
    }

    public function test_night_actions_are_filtered_by_role_visibility()
    {
        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
            'day_number' => 1,
        ]);

        // Создаем игроков
        $mafia1 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $mafia2 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $maniac = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MANIAC,
            'is_alive' => true
        ]);

        $citizen = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        // Создаем ночные действия
        $killAction = GameAction::factory()->create([
            'game_id' => $game->id,
            'player_id' => $mafia2->id,
            'target_id' => $citizen->id,
            'action_type' => ActionType::KILL,
            'phase' => GamePhase::NIGHT,
            'round' => 1,
        ]);

        $stabAction = GameAction::factory()->create([
            'game_id' => $game->id,
            'player_id' => $maniac->id,
            'target_id' => $citizen->id,
            'action_type' => ActionType::STAB,
            'phase' => GamePhase::NIGHT,
            'round' => 1,
        ]);

        // Тестируем как мафия1 видит действия
        $this->actingAs($mafia1->user);
        $response = $this->getJson(route('game.show', $game->id));

        $response->assertStatus(200);
        $gameData = $response->json('game');

        // Мафия должна видеть действия других мафиози, но не маньяка
        $actions = collect($gameData['actions'])->filter(); // Remove empty resources
        $actionIds = $actions->pluck('id')->toArray();

        $this->assertContains($killAction->id, $actionIds, 'Mafia should see other mafia actions');
        $this->assertNotContains($stabAction->id, $actionIds, 'Mafia should not see maniac actions');

        // Тестируем как маньяк видит действия
        $this->actingAs($maniac->user);
        $response = $this->getJson(route('game.show', $game->id));

        $response->assertStatus(200);
        $gameData = $response->json('game');

        // Маньяк должен видеть только свои действия
        $actions = collect($gameData['actions'])->filter();
        $actionIds = $actions->pluck('id')->toArray();

        $this->assertNotContains($killAction->id, $actionIds, 'Maniac should not see mafia actions');
        $this->assertContains($stabAction->id, $actionIds, 'Maniac should see own actions');

        // Тестируем как гражданин видит действия
        $this->actingAs($citizen->user);
        $response = $this->getJson(route('game.show', $game->id));

        $response->assertStatus(200);
        $gameData = $response->json('game');

        // Гражданин не должен видеть ночные действия других
        $actions = collect($gameData['actions'])->filter();
        $actionIds = $actions->pluck('id')->toArray();

        $this->assertNotContains($killAction->id, $actionIds, 'Citizen should not see mafia actions');
        $this->assertNotContains($stabAction->id, $actionIds, 'Citizen should not see maniac actions');
    }
}
