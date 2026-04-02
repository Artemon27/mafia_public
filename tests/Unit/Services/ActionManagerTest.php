<?php

namespace Tests\Unit\Services;

use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\Role;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Managers\ActionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActionManagerTest extends TestCase
{
    use RefreshDatabase;

    private ActionManager $actionManager;
    private Game $game;
    private GamePlayer $player;
    private GamePlayer $target;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actionManager = new ActionManager();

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

    public function test_get_action_returns_correct_handler()
    {
        $action = $this->actionManager->getAction(ActionType::VOTE);

        $this->assertNotNull($action);
        $this->assertEquals(ActionType::VOTE->value, $action->getActionType());
    }

    public function test_get_action_returns_null_for_unknown_type()
    {
        // This would be if we had an unknown action type
        $action = $this->actionManager->getAction(ActionType::NONE);

        $this->assertNull($action);
    }

    public function test_requires_target_returns_correct_value()
    {
        $this->assertTrue($this->actionManager->requiresTarget(ActionType::VOTE));
        $this->assertTrue($this->actionManager->requiresTarget(ActionType::KILL));
        $this->assertTrue($this->actionManager->requiresTarget(ActionType::HEAL));
        $this->assertTrue($this->actionManager->requiresTarget(ActionType::CHECK));
        $this->assertFalse($this->actionManager->requiresTarget(ActionType::EXECUTE));
        $this->assertFalse($this->actionManager->requiresTarget(ActionType::PARDON));
    }

    public function test_is_registered_returns_correct_value()
    {
        $this->assertTrue($this->actionManager->isRegistered(ActionType::VOTE));
        $this->assertTrue($this->actionManager->isRegistered(ActionType::KILL));
        $this->assertTrue($this->actionManager->isRegistered(ActionType::CHECK));
        $this->assertFalse($this->actionManager->isRegistered(ActionType::NONE));
    }

    public function test_get_registered_actions_returns_all_actions()
    {
        $actions = $this->actionManager->getRegisteredActions();

        $this->assertContains(ActionType::VOTE->value, $actions);
        $this->assertContains(ActionType::KILL->value, $actions);
        $this->assertContains(ActionType::STAB->value, $actions);
        $this->assertContains(ActionType::HEAL->value, $actions);
        $this->assertContains(ActionType::CHECK->value, $actions);
        $this->assertContains(ActionType::EXECUTE->value, $actions);
        $this->assertContains(ActionType::PARDON->value, $actions);
    }

    public function test_execute_successful_vote()
    {
        $this->actionManager->execute(ActionType::VOTE, $this->game, $this->player, $this->target);

        $this->assertDatabaseHas('game_actions', [
            'game_id' => $this->game->id,
            'player_id' => $this->player->id,
            'target_id' => $this->target->id,
            'action_type' => ActionType::VOTE->value,
        ]);
    }

    public function test_execute_throws_exception_for_unknown_action()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown action type: none');

        $this->actionManager->execute(ActionType::NONE, $this->game, $this->player, $this->target);
    }

    public function test_execute_validates_before_executing()
    {
        // Try to execute vote in wrong phase
        $this->game->update(['phase' => GamePhase::NIGHT]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Это действие доступно только в фазе \'День\'');

        $this->actionManager->execute(ActionType::VOTE, $this->game, $this->player, $this->target);
    }
}
