<?php

namespace Tests\Unit\Services;

use App\Managers\RoleManager;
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

class RoleVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private RoleManager $roleManager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->roleManager = new RoleManager();
    }

    public function test_mafia_can_see_other_mafia()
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

        // Проверяем что мафия видит других мафиози
        $this->assertTrue($this->roleManager->canSeePlayerRole($mafia1, $mafia2));
        $this->assertTrue($this->roleManager->canSeePlayerRole($mafia2, $mafia1));

        // Но не видит живых граждан
        $this->assertFalse($this->roleManager->canSeePlayerRole($mafia1, $citizen));
    }

    public function test_citizen_can_only_see_dead_players()
    {
        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::DAY,
        ]);

        // Создаем игроков
        $citizen1 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $citizen2 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $deadMafia = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => false
        ]);

        $aliveMafia = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        // Гражданин не видит живых игроков
        $this->assertFalse($this->roleManager->canSeePlayerRole($citizen1, $citizen2));
        $this->assertFalse($this->roleManager->canSeePlayerRole($citizen1, $aliveMafia));

        // Но видит мёртвых
        $this->assertTrue($this->roleManager->canSeePlayerRole($citizen1, $deadMafia));
    }

    public function test_get_visible_roles_for_mafia()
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

        $aliveCitizen = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $deadCitizen = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => false
        ]);

        $game->load('players');
        $visibleRoles = $this->roleManager->getVisibleRoles($game, $mafia1);

        // Мафия должна видеть: себя, других мафиози, мёртвых
        $this->assertArrayHasKey($mafia1->id, $visibleRoles);
        $this->assertArrayHasKey($mafia2->id, $visibleRoles);
        $this->assertArrayHasKey($deadCitizen->id, $visibleRoles);

        // Но не видеть живых граждан
        $this->assertArrayNotHasKey($aliveCitizen->id, $visibleRoles);

        // Проверяем значения ролей
        $this->assertEquals('mafia', $visibleRoles[$mafia1->id]);
        $this->assertEquals('mafia', $visibleRoles[$mafia2->id]);
        $this->assertEquals('citizen', $visibleRoles[$deadCitizen->id]);
    }

    public function test_get_visible_roles_for_citizen()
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

        $aliveMafia = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $deadMafia = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => false
        ]);

        $game->load('players');
        $visibleRoles = $this->roleManager->getVisibleRoles($game, $citizen);

        // Гражданин должен видеть только мёртвых
        $this->assertArrayNotHasKey($aliveMafia->id, $visibleRoles);
        $this->assertArrayHasKey($deadMafia->id, $visibleRoles);

        // Проверяем значения ролей
        $this->assertEquals('mafia', $visibleRoles[$deadMafia->id]);
    }

    public function test_mafia_can_see_other_mafia_night_actions()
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

        $citizen = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        // Создаем ночное действие мафии
        $killAction = GameAction::factory()->create([
            'game_id' => $game->id,
            'player_id' => $mafia2->id,
            'target_id' => $citizen->id,
            'action_type' => ActionType::KILL,
            'phase' => GamePhase::NIGHT,
            'round' => 1,
        ]);

        // Мафия должна видеть действия других мафиози
        $this->assertTrue($this->roleManager->canSeeNightAction($mafia1, $killAction));
        $this->assertTrue($this->roleManager->canSeeNightAction($mafia2, $killAction));

        // Гражданин не должен видеть ночные действия мафии
        $this->assertFalse($this->roleManager->canSeeNightAction($citizen, $killAction));
    }

    public function test_players_can_see_their_own_night_actions()
    {
        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
            'day_number' => 1,
        ]);

        // Создаем игроков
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

        $mafia = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        // Создаем ночное действие маньяка
        $stabAction = GameAction::factory()->create([
            'game_id' => $game->id,
            'player_id' => $maniac->id,
            'target_id' => $citizen->id,
            'action_type' => ActionType::STAB,
            'phase' => GamePhase::NIGHT,
            'round' => 1,
        ]);

        // Маньяк должен видеть свое действие
        $this->assertTrue($this->roleManager->canSeeNightAction($maniac, $stabAction));

        // Мафия не должна видеть действия маньяка
        $this->assertFalse($this->roleManager->canSeeNightAction($mafia, $stabAction));

        // Гражданин не должен видеть ночные действия
        $this->assertFalse($this->roleManager->canSeeNightAction($citizen, $stabAction));
    }

    public function test_all_players_can_see_day_actions()
    {
        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::DAY,
            'day_number' => 1,
        ]);

        // Создаем игроков
        $citizen1 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $citizen2 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $mafia = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        // Создаем дневное действие (голосование)
        $voteAction = GameAction::factory()->create([
            'game_id' => $game->id,
            'player_id' => $citizen1->id,
            'target_id' => $mafia->id,
            'action_type' => ActionType::VOTE,
            'phase' => GamePhase::DAY,
            'round' => 1,
        ]);

        // Все игроки должны видеть дневные действия
        $this->assertTrue($this->roleManager->canSeeNightAction($citizen1, $voteAction));
        $this->assertTrue($this->roleManager->canSeeNightAction($citizen2, $voteAction));
        $this->assertTrue($this->roleManager->canSeeNightAction($mafia, $voteAction));
    }
}
