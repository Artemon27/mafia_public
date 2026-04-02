<?php

namespace Tests\Unit\Services\Roles;

use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\Role;
use App\Models\Game;
use App\Models\GameAction;
use App\Models\GamePlayer;
use App\Models\User;
use App\Services\Roles\KomissarRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KomissarRoleTest extends TestCase
{
    use RefreshDatabase;

    private KomissarRole $komisarRole;
    private Game $game;
    private GamePlayer $komisarPlayer;
    private GamePlayer $targetPlayer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->komisarRole = new KomissarRole();

        // Создаем игру
        $this->game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
            'day_number' => 1,
        ]);

        // Создаем игроков
        $this->komisarPlayer = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'role' => Role::KOMISSAR,
            'is_alive' => true,
        ]);

        $this->targetPlayer = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'role' => Role::MAFIA,
            'is_alive' => true,
            'is_checked' => false,
        ]);
    }

    public function test_get_role_returns_komissar()
    {
        $this->assertEquals('komissar', $this->komisarRole->getRole());
    }

    public function test_get_night_action_type_returns_check()
    {
        $this->assertEquals(ActionType::CHECK, $this->komisarRole->getNightActionType());
    }

    public function test_can_perform_night_action_returns_true()
    {
        $this->assertTrue($this->komisarRole->canPerformNightAction());
    }

    public function test_process_night_action_marks_target_as_checked()
    {
        $this->komisarRole->processNightAction($this->game, $this->komisarPlayer, $this->targetPlayer);

        $this->targetPlayer->refresh();
        $this->assertTrue($this->targetPlayer->is_checked);
    }

    public function test_get_available_targets_returns_all_alive_players()
    {
        $targets = $this->komisarRole->getAvailableTargets($this->game, $this->komisarPlayer);

        $this->assertCount(1, $targets); // Only target player, komissar excluded

        // Проверяем что в targets есть наш targetPlayer по ID
        $targetIds = array_column($targets, 'id');
        $this->assertContains($this->targetPlayer->id, $targetIds);

        // Проверяем что комиссар исключен
        $this->assertNotContains($this->komisarPlayer->id, $targetIds);
    }

    public function test_is_valid_target_returns_true_for_alive_player()
    {
        $this->assertTrue($this->komisarRole->isValidTarget($this->game, $this->komisarPlayer, $this->targetPlayer));
    }

    public function test_is_valid_target_returns_false_for_dead_player()
    {
        $this->targetPlayer->update(['is_alive' => false]);

        $this->assertFalse($this->komisarRole->isValidTarget($this->game, $this->komisarPlayer, $this->targetPlayer));
    }

    public function test_is_valid_target_returns_false_for_null_target()
    {
        $this->assertFalse($this->komisarRole->isValidTarget($this->game, $this->komisarPlayer, null));
    }

    public function test_process_night_effects_adds_heal_attempts()
    {
        // Создаем действие проверки
        GameAction::factory()->create([
            'game_id' => $this->game->id,
            'player_id' => $this->komisarPlayer->id,
            'target_id' => $this->targetPlayer->id,
            'action_type' => ActionType::CHECK,
            'phase' => GamePhase::NIGHT,
            'round' => 1,
        ]);

        $playerEffects = [
            $this->targetPlayer->id => [
                'player' => $this->targetPlayer,
                'kill_attempts' => 0,
                'stab_attempts' => 0,
                'heal_attempts' => 0,
                'check_attempts' => 0,
                'killers' => [],
                'healers' => [],
                'checkers' => []
            ]
        ];

        $this->komisarRole->processNightEffects($this->game, $playerEffects);

        $this->assertEquals(1, $playerEffects[$this->targetPlayer->id]['check_attempts']);
        $this->assertContains($this->komisarPlayer->user->name . ' (Комиссар)', $playerEffects[$this->targetPlayer->id]['checkers']);
    }

    public function test_can_see_player_role_returns_true_for_dead_player()
    {
        $this->targetPlayer->update(['is_alive' => false]);

        $this->assertTrue($this->komisarRole->canSeePlayerRole($this->komisarPlayer, $this->targetPlayer));
    }

    public function test_can_see_player_role_returns_true_for_checked_player()
    {
        $this->targetPlayer->update(['is_checked' => true]);

        $this->assertTrue($this->komisarRole->canSeePlayerRole($this->komisarPlayer, $this->targetPlayer));
    }

    public function test_can_see_player_role_returns_false_for_alive_unchecked_player()
    {
        $this->assertFalse($this->komisarRole->canSeePlayerRole($this->komisarPlayer, $this->targetPlayer));
    }

    public function test_komissar_can_check_and_heal_simultaneously()
    {
        // Создаем мафию, которая хочет убить цель
        $mafiaPlayer = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'role' => Role::MAFIA,
            'is_alive' => true,
        ]);

        // Мафия атакует
        GameAction::factory()->create([
            'game_id' => $this->game->id,
            'player_id' => $mafiaPlayer->id,
            'target_id' => $this->targetPlayer->id,
            'action_type' => ActionType::KILL,
            'phase' => GamePhase::NIGHT,
            'round' => 1,
        ]);

        // Комиссар проверяет ту же цель
        GameAction::factory()->create([
            'game_id' => $this->game->id,
            'player_id' => $this->komisarPlayer->id,
            'target_id' => $this->targetPlayer->id,
            'action_type' => ActionType::CHECK,
            'phase' => GamePhase::NIGHT,
            'round' => 1,
        ]);

        $playerEffects = [
            $this->targetPlayer->id => [
                'player' => $this->targetPlayer,
                'kill_attempts' => 1, // Атака мафии
                'stab_attempts' => 0,
                'heal_attempts' => 0,
                'check_attempts' => 0,
                'killers' => [$mafiaPlayer->user->name . ' (Мафия)'],
                'healers' => [],
                'checkers' => []
            ]
        ];

        $this->komisarRole->processNightEffects($this->game, $playerEffects);

        // Комиссар должен добавить проверку
        $this->assertEquals(1, $playerEffects[$this->targetPlayer->id]['check_attempts']);
        $this->assertContains($this->komisarPlayer->user->name . ' (Комиссар)', $playerEffects[$this->targetPlayer->id]['checkers']);
    }
}
