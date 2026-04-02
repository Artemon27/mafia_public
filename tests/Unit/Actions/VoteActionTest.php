<?php

namespace Tests\Unit\Actions;

use App\Actions\Game\VoteAction;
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

class VoteActionTest extends TestCase
{
    use RefreshDatabase;

    private VoteAction $voteAction;
    private Game $game;
    private GamePlayer $player;
    private GamePlayer $target;

    protected function setUp(): void
    {
        parent::setUp();

        $this->voteAction = new VoteAction();

        // Create test game
        $this->game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::DAY,
            'day_number' => 1,
        ]);

        // Create test players
        $this->player = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true,
        ]);

        $this->target = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'role' => Role::MAFIA,
            'is_alive' => true,
        ]);
    }

    public function test_get_action_type()
    {
        $this->assertEquals(ActionType::VOTE->value, $this->voteAction->getActionType());
    }

    public function test_get_required_phase()
    {
        $this->assertEquals(GamePhase::DAY, $this->voteAction->getRequiredPhase());
    }

    public function test_requires_target()
    {
        $this->assertTrue($this->voteAction->requiresTarget());
    }

    public function test_validate_success()
    {
        $this->expectNotToPerformAssertions();
        $this->voteAction->validate($this->game, $this->player, $this->target);
    }

    public function test_validate_fails_when_game_not_in_progress()
    {
        $this->game->update(['status' => GameStatus::FINISHED]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Игра не активна');

        $this->voteAction->validate($this->game, $this->player, $this->target);
    }

    public function test_validate_fails_when_player_dead()
    {
        $this->player->update(['is_alive' => false]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Вы не можете совершать действия');

        $this->voteAction->validate($this->game, $this->player, $this->target);
    }

    public function test_validate_fails_when_wrong_phase()
    {
        $this->game->update(['phase' => GamePhase::NIGHT]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Это действие доступно только в фазе \'День\'');

        $this->voteAction->validate($this->game, $this->player, $this->target);
    }

    public function test_validate_fails_when_no_target()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Для этого действия требуется цель');

        $this->voteAction->validate($this->game, $this->player, null);
    }

    public function test_validate_fails_when_target_dead()
    {
        $this->target->update(['is_alive' => false]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Цель уже мертва');

        $this->voteAction->validate($this->game, $this->player, $this->target);
    }

    public function test_validate_fails_when_targeting_self()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Нельзя выбирать себя');

        $this->voteAction->validate($this->game, $this->player, $this->player);
    }

    public function test_validate_fails_when_already_voted()
    {
        // Create existing vote
        GameAction::factory()->create([
            'game_id' => $this->game->id,
            'player_id' => $this->player->id,
            'action_type' => ActionType::VOTE,
            'phase' => GamePhase::DAY,
            'round' => 1,
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Вы уже проголосовали в этом раунде');

        $this->voteAction->validate($this->game, $this->player, $this->target);
    }

    public function test_execute_creates_vote_action()
    {
        $this->voteAction->execute($this->game, $this->player, $this->target);

        $this->assertDatabaseHas('game_actions', [
            'game_id' => $this->game->id,
            'player_id' => $this->player->id,
            'target_id' => $this->target->id,
            'action_type' => ActionType::VOTE->value,
            'phase' => GamePhase::DAY->value,
            'round' => 1,
        ]);
    }

    public function test_execute_sends_system_message()
    {
        $this->voteAction->execute($this->game, $this->player, $this->target);

        $this->assertDatabaseHas('game_messages', [
            'game_id' => $this->game->id,
            'user_id' => null,
            'type' => 'system',
            'phase' => GamePhase::DAY->value,
        ]);
    }
}
