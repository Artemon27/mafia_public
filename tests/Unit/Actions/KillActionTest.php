<?php

namespace Tests\Unit\Actions;

use App\Actions\Game\KillAction;
use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\Role;
use App\Models\Game;
use App\Models\GameAction;
use App\Models\GamePlayer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KillActionTest extends TestCase
{
    use RefreshDatabase;

    private KillAction $killAction;
    private Game $game;
    private GamePlayer $mafiaPlayer;
    private GamePlayer $citizenPlayer;
    private GamePlayer $target;
    private User $user;
    private User $targetUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->killAction = new KillAction();

        $this->user = User::factory()->create([
            'id' => 1,
            'name' => 'Test User',
        ]);

        $this->targetUser = User::factory()->create([
            'id' => 2,
            'name' => 'Test User',
        ]);

        // Create test game
        $this->game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
            'day_number' => 1,
            'revision' => 1,
        ]);

        // Create test players
        $this->mafiaPlayer = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->user->id,
            'role' => Role::MAFIA,
            'is_alive' => true,
        ]);

        $this->citizenPlayer = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true,
        ]);

        $this->target = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->targetUser->id,
            'role' => Role::CITIZEN,
            'is_alive' => true,
        ]);
    }

    public function test_get_action_type()
    {
        $this->assertEquals(ActionType::KILL->value, $this->killAction->getActionType());
    }

    public function test_get_required_phase()
    {
        $this->assertEquals(GamePhase::NIGHT, $this->killAction->getRequiredPhase());
    }

    public function test_requires_target()
    {
        $this->assertTrue($this->killAction->requiresTarget());
    }

    public function test_validate_success_for_mafia()
    {
        $this->expectNotToPerformAssertions();
        $this->killAction->validate($this->game, $this->mafiaPlayer, $this->target);
    }

    public function test_validate_fails_for_non_mafia()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Только мафия может убивать');

        $this->killAction->validate($this->game, $this->citizenPlayer, $this->target);
    }

    public function test_validate_fails_when_mafia_already_acted()
    {
        // Create existing kill action
        GameAction::factory()->create([
            'game_id' => $this->game->id,
            'player_id' => $this->mafiaPlayer->id,
            'action_type' => ActionType::KILL,
            'phase' => GamePhase::NIGHT,
            'round' => 1,
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Мафия уже действовала этой ночью');

        $this->killAction->validate($this->game, $this->mafiaPlayer, $this->target);
    }

    public function test_execute_creates_kill_action()
    {
        $this->killAction->execute($this->game, $this->mafiaPlayer, $this->target);

        $this->assertDatabaseHas('game_actions', [
            'game_id' => $this->game->id,
            'player_id' => $this->mafiaPlayer->id,
            'target_id' => $this->target->id,
            'action_type' => ActionType::KILL,
            'phase' => GamePhase::NIGHT,
            'round' => $this->game->day_number,
        ]);
    }

    public function test_execute_sends_system_message()
    {
        
        $this->killAction->execute($this->game, $this->mafiaPlayer, $this->target);

        $this->assertDatabaseHas('game_messages', [
            'game_id' => $this->game->id,
            'user_id' => null,
            'type' => 'system',
            'phase' => GamePhase::NIGHT->value,
        ]);
    }
}
