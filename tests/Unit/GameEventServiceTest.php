<?php

namespace Tests\Unit;

use Tests\TestCase;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameEvent;
use App\Models\User;
use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\GameEventStatus;
use App\Enums\GameEventType;
use App\Services\GameEventService;
use Illuminate\Foundation\Testing\RefreshDatabase;

class GameEventServiceTest extends TestCase
{
    use RefreshDatabase;

    private GameEventService $service;
    private Game $game;
    private GamePlayer $player;
    private GamePlayer $target;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->service = app(GameEventService::class);
        
        // Create test data
        $creator = User::factory()->create();
        $playerUser = User::factory()->create();
        $targetUser = User::factory()->create();
        
        $this->game = Game::factory()->create([
            'creator_id' => $creator->id,
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::DAY,
            'day_number' => 1,
        ]);
        
        $this->player = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $playerUser->id,
            'is_alive' => true,
        ]);
        
        $this->target = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $targetUser->id,
            'is_alive' => true,
        ]);
    }

    public function test_create_player_action_event(): void
    {
        $event = $this->service->createPlayerActionEvent(
            $this->game,
            $this->player,
            ActionType::VOTE,
            $this->target
        );

        $this->assertInstanceOf(GameEvent::class, $event);
        $this->assertEquals($this->game->id, $event->game_id);
        $this->assertEquals($this->player->id, $event->player_id);
        $this->assertEquals($this->target->id, $event->target_id);
        $this->assertEquals(GameEventType::PLAYER_ACTION, $event->event_type);
        $this->assertEquals(ActionType::VOTE, $event->action_type);
        $this->assertEquals(GamePhase::DAY, $event->phase);
        $this->assertEquals(1, $event->day_number);
        $this->assertEquals(GameEventStatus::PENDING, $event->status);
        $this->assertNotNull($event->payload);
    }

    public function test_get_pending_events(): void
    {
        // Create some events
        $this->service->createPlayerActionEvent(
            $this->game,
            $this->player,
            ActionType::VOTE,
            $this->target
        );
        
        $event2 = $this->service->createPlayerActionEvent(
            $this->game,
            $this->player,
            ActionType::KILL,
            $this->target
        );
        
        // Mark one as applied
        $event2->update(['status' => GameEventStatus::APPLIED]);
        
        $pendingEvents = $this->service->getPendingEvents($this->game);
        
        $this->assertCount(1, $pendingEvents);
        $this->assertEquals(GameEventStatus::PENDING, $pendingEvents->first()->status);
    }

    public function test_get_pending_events_filtered_by_phase(): void
    {
        // Create events in different phases
        $this->service->createPlayerActionEvent(
            $this->game,
            $this->player,
            ActionType::VOTE,
            $this->target
        );
        
        // Create another event for a different phase
        $nightEvent = GameEvent::create([
            'game_id' => $this->game->id,
            'player_id' => $this->player->id,
            'event_type' => GameEventType::PLAYER_ACTION,
            'action_type' => ActionType::KILL,
            'phase' => GamePhase::NIGHT,
            'day_number' => 1,
            'status' => GameEventStatus::PENDING,
        ]);
        
        $dayEvents = $this->service->getPendingEvents($this->game, GamePhase::DAY);
        $nightEvents = $this->service->getPendingEvents($this->game, GamePhase::NIGHT);
        
        $this->assertCount(1, $dayEvents);
        $this->assertCount(1, $nightEvents);
        $this->assertEquals(ActionType::VOTE, $dayEvents->first()->action_type);
        $this->assertEquals(ActionType::KILL, $nightEvents->first()->action_type);
    }

    public function test_apply_event(): void
    {
        $event = $this->service->createPlayerActionEvent(
            $this->game,
            $this->player,
            ActionType::VOTE,
            $this->target
        );
        
        $this->service->applyEvent($event);
        
        $event->refresh();
        $this->assertEquals(GameEventStatus::APPLIED, $event->status);
        $this->assertNotNull($event->applied_at);
    }

    public function test_cancel_event(): void
    {
        $event = $this->service->createPlayerActionEvent(
            $this->game,
            $this->player,
            ActionType::VOTE,
            $this->target
        );
        
        $reason = 'Phase changed';
        $this->service->cancelEvent($event, $reason);
        
        $event->refresh();
        $this->assertEquals(GameEventStatus::CANCELLED, $event->status);
        $this->assertEquals($reason, $event->cancellation_reason);
        $this->assertNotNull($event->cancelled_at);
    }

    public function test_cancel_old_phase_events(): void
    {
        // Create events in DAY phase
        $event1 = $this->service->createPlayerActionEvent(
            $this->game,
            $this->player,
            ActionType::VOTE,
            $this->target
        );
        
        $event2 = GameEvent::create([
            'game_id' => $this->game->id,
            'player_id' => $this->player->id,
            'event_type' => GameEventType::PLAYER_ACTION,
            'action_type' => ActionType::VOTE,
            'phase' => GamePhase::DAY,
            'day_number' => 1,
            'status' => GameEventStatus::PENDING,
        ]);
        
        // Create an event in NIGHT phase
        $nightEvent = GameEvent::create([
            'game_id' => $this->game->id,
            'player_id' => $this->player->id,
            'event_type' => GameEventType::PLAYER_ACTION,
            'action_type' => ActionType::KILL,
            'phase' => GamePhase::NIGHT,
            'day_number' => 1,
            'status' => GameEventStatus::PENDING,
        ]);
        
        // Cancel all DAY phase events
        $this->service->cancelOldPhaseEvents($this->game, GamePhase::DAY);
        
        $event1->refresh();
        $event2->refresh();
        $nightEvent->refresh();
        
        $this->assertEquals(GameEventStatus::CANCELLED, $event1->status);
        $this->assertEquals(GameEventStatus::CANCELLED, $event2->status);
        $this->assertEquals(GameEventStatus::PENDING, $nightEvent->status);
    }

    public function test_get_event_statistics(): void
    {
        // Create events with different statuses
        $event1 = $this->service->createPlayerActionEvent(
            $this->game,
            $this->player,
            ActionType::VOTE,
            $this->target
        );
        
        $event2 = $this->service->createPlayerActionEvent(
            $this->game,
            $this->player,
            ActionType::KILL,
            $this->target
        );
        
        $this->service->applyEvent($event1);
        $this->service->cancelEvent($event2, 'Test');
        
        $event3 = $this->service->createPlayerActionEvent(
            $this->game,
            $this->player,
            ActionType::HEAL,
            $this->target
        );
        
        $stats = $this->service->getEventStatistics($this->game);
        
        $this->assertEquals(3, $stats['total']);
        $this->assertEquals(1, $stats['pending']);
        $this->assertEquals(1, $stats['applied']);
        $this->assertEquals(1, $stats['cancelled']);
    }
}
