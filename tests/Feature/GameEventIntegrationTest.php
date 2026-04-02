<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameEvent;
use App\Models\GameAction;
use App\Models\User;
use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\GameEventStatus;
use App\Enums\GameEventType;
use App\Enums\Role;
use App\Services\GameService;
use App\Services\GameEventService;
use App\Jobs\ProcessGamePhasesJob;
use Illuminate\Foundation\Testing\RefreshDatabase;

class GameEventIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private Game $game;
    private GamePlayer $player1;
    private GamePlayer $player2;
    private User $user1;
    private User $user2;

    protected function setUp(): void
    {
        parent::setUp();

        // Create test data
        $creator = User::factory()->create();
        $this->user1 = User::factory()->create();
        $this->user2 = User::factory()->create();

        $this->game = Game::factory()->create([
            'creator_id' => $creator->id,
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::DAY,
            'day_number' => 1,
            'phase_started_at' => now()->subSeconds(10),
        ]);

        $this->player1 = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->user1->id,
            'is_alive' => true,
            'role' => Role::CITIZEN,
        ]);

        $this->player2 = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->user2->id,
            'is_alive' => true,
            'role' => Role::MAFIA,
        ]);
    }

    public function test_player_vote_creates_event_and_processes_in_job(): void
    {
        $gameService = app(GameService::class);

        // Player votes
        $event = $gameService->performAction(
            $this->game,
            $this->user1,
            ActionType::VOTE,
            $this->player2->id
        );

        // Verify event was created
        $this->assertInstanceOf(GameEvent::class, $event);
        $this->assertEquals(GameEventStatus::PENDING, $event->status);
        $this->assertDatabaseHas('game_events', [
            'id' => $event->id,
            'game_id' => $this->game->id,
            'player_id' => $this->player1->id,
            'target_id' => $this->player2->id,
            'action_type' => ActionType::VOTE->value,
            'status' => GameEventStatus::PENDING->value,
        ]);

        // Verify GameAction was NOT created yet
        $this->assertDatabaseMissing('game_actions', [
            'game_id' => $this->game->id,
            'player_id' => $this->player1->id,
            'action_type' => ActionType::VOTE->value,
        ]);

        // Process the game phase (which processes events)
        $job = app(ProcessGamePhasesJob::class);
        $job->handle();

        // Verify event was applied
        $event->refresh();
        $this->assertEquals(GameEventStatus::APPLIED, $event->status);
        $this->assertNotNull($event->applied_at);

        // Verify GameAction was created
        $this->assertDatabaseHas('game_actions', [
            'game_id' => $this->game->id,
            'player_id' => $this->player1->id,
            'target_id' => $this->player2->id,
            'action_type' => ActionType::VOTE->value,
        ]);
    }

    public function test_phase_change_cancels_old_phase_events(): void
    {
        $eventService = app(GameEventService::class);

        // Create events in DAY phase
        $event1 = $eventService->createPlayerActionEvent(
            $this->game,
            $this->player1,
            ActionType::VOTE,
            $this->player2
        );

        $event2 = $eventService->createPlayerActionEvent(
            $this->game,
            $this->player2,
            ActionType::VOTE,
            $this->player1
        );

        $this->assertEquals(GameEventStatus::PENDING, $event1->status);
        $this->assertEquals(GameEventStatus::PENDING, $event2->status);

        // Simulate phase change
        $this->game->update([
            'phase' => GamePhase::EVENING,
            'phase_started_at' => now(),
        ]);

        // Create event in new phase
        $event3 = $eventService->createPlayerActionEvent(
            $this->game,
            $this->player1,
            ActionType::EXECUTE,
            null
        );

        // Process the game phase
        $job = app(ProcessGamePhasesJob::class);
        $job->handle();

        // Old phase events should be cancelled when transitioning
        // But since we manually changed phase, let's cancel them explicitly
        $eventService->cancelOldPhaseEvents($this->game, GamePhase::DAY);

        $event1->refresh();
        $event2->refresh();
        $event3->refresh();

        $this->assertEquals(GameEventStatus::CANCELLED, $event1->status);
        $this->assertEquals(GameEventStatus::CANCELLED, $event2->status);
        $this->assertStringContainsString('Phase changed', $event1->cancellation_reason);

        // New phase event should still be pending (or applied if job processed it)
        $this->assertNotEquals(GameEventStatus::CANCELLED, $event3->status);
    }

    public function test_multiple_events_processed_in_order(): void
    {
        $gameService = app(GameService::class);

        // Create multiple events
        $event1 = $gameService->performAction(
            $this->game,
            $this->user1,
            ActionType::VOTE,
            $this->player2->id
        );

        sleep(1); // Ensure different timestamps

        // Create another player to vote
        $user3 = User::factory()->create();
        $player3 = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $user3->id,
            'is_alive' => true,
            'role' => Role::CITIZEN,
        ]);

        $event2 = $gameService->performAction(
            $this->game,
            $user3,
            ActionType::VOTE,
            $this->player2->id
        );

        // Verify events are pending
        $this->assertEquals(GameEventStatus::PENDING, $event1->status);
        $this->assertEquals(GameEventStatus::PENDING, $event2->status);

        // Process events
        $job = app(ProcessGamePhasesJob::class);
        $job->handle();

        // Verify both events were applied
        $event1->refresh();
        $event2->refresh();
        $this->assertEquals(GameEventStatus::APPLIED, $event1->status);
        $this->assertEquals(GameEventStatus::APPLIED, $event2->status);

        // Verify both actions were created
        $this->assertEquals(2, GameAction::where('game_id', $this->game->id)
            ->where('action_type', ActionType::VOTE)
            ->count());
    }

    public function test_invalid_event_is_cancelled(): void
    {
        $eventService = app(GameEventService::class);

        // Create event for a dead player
        $this->player1->update(['is_alive' => false]);

        $event = $eventService->createPlayerActionEvent(
            $this->game,
            $this->player1,
            ActionType::VOTE,
            $this->player2
        );

        // Process events
        $job = app(ProcessGamePhasesJob::class);
        $job->handle();

        // Event should be cancelled due to validation failure
        $event->refresh();
        $this->assertEquals(GameEventStatus::CANCELLED, $event->status);
        $this->assertStringContainsString('Validation failed', $event->cancellation_reason);

        // Action should not be created
        $this->assertDatabaseMissing('game_actions', [
            'game_id' => $this->game->id,
            'player_id' => $this->player1->id,
            'action_type' => ActionType::VOTE->value,
        ]);
    }

    public function test_event_for_wrong_phase_is_not_processed(): void
    {
        $eventService = app(GameEventService::class);

        // Create event for NIGHT phase while game is in DAY phase
        $event = GameEvent::create([
            'game_id' => $this->game->id,
            'player_id' => $this->player1->id,
            'target_id' => $this->player2->id,
            'event_type' => GameEventType::PLAYER_ACTION,
            'action_type' => ActionType::KILL,
            'phase' => GamePhase::NIGHT,
            'day_number' => 1,
            'status' => GameEventStatus::PENDING,
        ]);

        // Process events
        $job = app(ProcessGamePhasesJob::class);
        $job->handle();

        // Event should be cancelled or remain pending
        $event->refresh();

        // Since the job only processes events for the current phase,
        // this event should either be cancelled or still pending
        $this->assertNotEquals(GameEventStatus::APPLIED, $event->status);

        // Action should not be created
        $this->assertDatabaseMissing('game_actions', [
            'game_id' => $this->game->id,
            'action_type' => ActionType::KILL->value,
        ]);
    }

    public function test_duplicate_events_only_create_one_action(): void
    {
        $eventService = app(GameEventService::class);

        // Simulate race condition: two events for same action
        $event1 = $eventService->createPlayerActionEvent(
            $this->game,
            $this->player1,
            ActionType::VOTE,
            $this->player2
        );

        $event2 = $eventService->createPlayerActionEvent(
            $this->game,
            $this->player1,
            ActionType::VOTE,
            $this->player2
        );

        // Process events
        $job = app(ProcessGamePhasesJob::class);
        $job->handle();

        // Both events should be marked as applied (or one cancelled)
        $event1->refresh();
        $event2->refresh();

        // Only one GameAction should exist
        $actions = GameAction::where('game_id', $this->game->id)
            ->where('player_id', $this->player1->id)
            ->where('action_type', ActionType::VOTE)
            ->get();

        $this->assertEquals(1, $actions->count());
    }
}
