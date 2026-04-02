<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameAction;
use App\Models\GameEvent;
use App\Models\GamePlayer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Enums\GameStatus;
use App\Jobs\ProcessGamePhasesJob;

class GameActionsTest extends TestCase
{
    use RefreshDatabase;

    protected $user;
    protected $game;
    protected $player;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => 'day',
            'phase_started_at' => now()
        ]);
        $this->player = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->user->id,
            'is_alive' => true,
            'role' => 'citizen'
        ]);
    }

    public function test_player_can_vote_during_day_phase()
    {
        $this->game->update(['day_number' => 1]);
        
        $target = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'is_alive' => true
        ]);

        $response = $this->actingAs($this->user)
            ->post("/games/{$this->game->id}/vote", [
                'target_id' => $target->id
            ]);

        $response->assertRedirect();

        // Проверяем что событие создалось
        $event = GameEvent::where([
            'game_id' => $this->game->id,
            'player_id' => $this->player->id,
            'target_id' => $target->id,
        ])->first();

        $this->assertNotNull($event);
        $this->assertEquals('vote', $event->action_type->value);
        $this->assertEquals('day', $event->phase->value);
        $this->assertEquals('pending', $event->status->value);

        // Process events through the job
        $job = app(ProcessGamePhasesJob::class);
        $job->handle();

        // Теперь проверяем что действие записалось в базу
        $action = \App\Models\GameAction::where([
            'game_id' => $this->game->id,
            'player_id' => $this->player->id,
            'target_id' => $target->id,
        ])->first();

        $this->assertNotNull($action);
        $this->assertEquals('vote', $action->action_type->value);
        $this->assertEquals('day', $action->phase->value);
    }

    public function test_mafia_can_kill_during_night_phase()
    {
        $this->game->update(['phase' => 'night', 'day_number' => 1]);
        $this->player->update(['role' => 'mafia']);

        $target = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'is_alive' => true
        ]);

        $response = $this->actingAs($this->user)
            ->post("/games/{$this->game->id}/night-action", [
                'target_id' => $target->id
            ]);

        $response->assertRedirect();

        // Проверяем что событие создалось
        $event = GameEvent::where([
            'game_id' => $this->game->id,
            'player_id' => $this->player->id,
            'target_id' => $target->id,
        ])->first();

        $this->assertNotNull($event);
        $this->assertEquals('kill', $event->action_type->value);
        $this->assertEquals('night', $event->phase->value);
        $this->assertEquals('pending', $event->status->value);

        // Process events through the job
        $job = app(ProcessGamePhasesJob::class);
        $job->handle();

        // Теперь проверяем что действие записалось в базу
        $action = GameAction::where([
            'game_id' => $this->game->id,
            'player_id' => $this->player->id,
            'target_id' => $target->id,
        ])->first();

        $this->assertNotNull($action);
        $this->assertEquals('kill', $action->action_type->value);
        $this->assertEquals('night', $action->phase->value);
    }

    public function test_player_cannot_vote_for_own_execution()
    {
        $this->game->update([
            'phase' => 'evening',
            'nominated_player_id' => $this->player->id
        ]);

        $response = $this->actingAs($this->user)
            ->post("/games/{$this->game->id}/execute-vote", [
                'execute' => true
            ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors(['error']);
    }

    public function test_game_updates_api_returns_correct_data()
    {
        $response = $this->actingAs($this->user)
            ->get("/games/{$this->game->id}/updates");

        $response->assertOk();
        $response->assertJsonStructure([
            'game' => [
                'id',
                'status',
                'phase',
                'players'
            ],
            'currentPlayer' => [
                'id',
                'is_alive',
                'role'
            ],
            'timestamp'
        ]);
    }
}
