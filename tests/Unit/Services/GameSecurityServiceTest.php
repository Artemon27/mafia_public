<?php

namespace Tests\Unit\Services;

use App\Services\GameSecurityService;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Enums\Role;
use App\Enums\GameStatus;
use App\Enums\GamePhase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameSecurityServiceTest extends TestCase
{
    use RefreshDatabase;

    private GameSecurityService $gameSecurityService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gameSecurityService = app(GameSecurityService::class);
    }

    public function test_prepare_game_data_for_player_hides_enemy_roles()
    {
        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::DAY,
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

        $game->load('players');
        $result = $this->gameSecurityService->prepareGameDataForPlayer($game, $citizen);

        // Проверяем что в результате скрыты роли живых врагов
        $citizenData = $result['game']->players->firstWhere('id', $citizen->id);
        $mafiaData = $result['game']->players->firstWhere('id', $mafia->id);
        $deadData = $result['game']->players->firstWhere('id', $deadPlayer->id);

                // Гражданин не должен видеть роль живой мафии
        $this->assertEquals(\App\Enums\Role::UNASSIGNED, $mafiaData->role);

        // Но должен видеть роль мёртвого игрока
        $this->assertEquals('maniac', $deadData->role->value);

        // И видимые роли должны быть в отдельном массиве
        $this->assertArrayNotHasKey($mafia->id, $result['visibleRoles']);
        $this->assertArrayHasKey($deadPlayer->id, $result['visibleRoles']);
    }

    public function test_prepare_game_data_for_mafia_shows_team_roles()
    {
        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::DAY,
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

        $game->load('players');
                $result = $this->gameSecurityService->prepareGameDataForPlayer($game, $mafia1);

        $mafia1Data = $result['game']->players->firstWhere('id', $mafia1->id);
        $mafia2Data = $result['game']->players->firstWhere('id', $mafia2->id);
        $citizenData = $result['game']->players->firstWhere('id', $citizen->id);

        // Мафия должна видеть других мафиози
        $this->assertEquals('mafia', $mafia1Data->role->value);
        $this->assertEquals('mafia', $mafia2Data->role->value);

        // Но не должна видеть живых граждан
        $this->assertEquals(\App\Enums\Role::UNASSIGNED, $citizenData->role);
    }

    public function test_hide_all_roles_in_games_hides_all_roles()
    {
        // Создаем игры
        $game1 = Game::factory()->create(['status' => GameStatus::WAITING]);
        $game2 = Game::factory()->create(['status' => GameStatus::IN_PROGRESS]);

        GamePlayer::factory()->create([
            'game_id' => $game1->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        GamePlayer::factory()->create([
            'game_id' => $game2->id,
            'role' => Role::CITIZEN,
            'is_alive' => false
        ]);

        $games = collect([$game1->load('players'), $game2->load('players')]);
        $result = $this->gameSecurityService->hideAllRolesInGames($games);

        // Проверяем что все роли скрыты (возвращаются массивы для списков)
        foreach ($result as $gameData) {
            foreach ($gameData['players'] as $player) {
                $this->assertEquals('unassigned', $player['role']);
            }
        }
    }

    public function test_hide_all_roles_in_game_single_game()
    {
        // Создаем игру
        $game = Game::factory()->create(['status' => GameStatus::WAITING]);

        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => false
        ]);

        $game->load('players');
        $result = $this->gameSecurityService->hideAllRolesInGame($game);

        // Проверяем что все роли скрыты
        foreach ($result->players as $player) {
            $this->assertEquals(\App\Enums\Role::UNASSIGNED, $player->role);
        }
    }

    public function test_can_user_access_game()
    {
        // Создаем игру
        $game = Game::factory()->create();

        // Создаем игрока
        $player = GamePlayer::factory()->create(['game_id' => $game->id]);

        // Создаем пользователя не в игре
        $outsider = \App\Models\User::factory()->create();

        // Игрок должен иметь доступ
        $this->assertTrue($this->gameSecurityService->canUserAccessGame($game, $player->user));

        // Посторонний не должен
        $this->assertFalse($this->gameSecurityService->canUserAccessGame($game, $outsider));
    }
}
