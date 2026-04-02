<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Jobs\ProcessGamePhasesJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\GamePlayer;
use App\Enums\GameStatus;

class GamePhaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_game_phase_transitions_correctly()
    {
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => 'day',
            'phase_started_at' => now()->subMinutes(6) // Превышено время фазы (5 минут)
        ]);

        // Добавляем игроков в игру с ролями
        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'is_alive' => true,
            'role' => 'citizen'
        ]);
        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'is_alive' => true,
            'role' => 'citizen'
        ]);
        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'is_alive' => true,
            'role' => 'mafia'
        ]);
        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'is_alive' => true,
            'role' => 'maniac'
        ]);

        // Запускаем Job напрямую
        $job = app(ProcessGamePhasesJob::class);
        $job->handle();

        $game->refresh();

        // Фаза должна смениться с day на evening
        $this->assertEquals('evening', $game->phase->value);
        $this->assertTrue($game->phase_started_at->greaterThan(now()->subSeconds(5)));
    }

    public function test_stuck_phase_detection()
    {
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => 'evening',
            'phase_started_at' => now()->subMinutes(6) // Значительно превышено время (5 минут)
        ]);

        // Добавляем игроков в игру с ролями
        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'is_alive' => true,
            'role' => 'citizen'
        ]);
        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'is_alive' => true,
            'role' => 'citizen'
        ]);
        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'is_alive' => true,
            'role' => 'mafia'
        ]);
        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'is_alive' => true,
            'role' => 'maniac'
        ]);

        // Запускаем Job напрямую
        $job = app(ProcessGamePhasesJob::class);
        $job->handle();

        $game->refresh();

        // Фаза должна смениться на night (evening -> night)
        $this->assertEquals('night', $game->phase->value);
    }

    public function test_future_phase_start_time_correction()
    {
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => 'day',
            'phase_started_at' => now()->addMinutes(10) // Время в будущем
        ]);

        // Добавляем игроков в игру
        GamePlayer::factory()->count(4)->create([
            'game_id' => $game->id,
            'is_alive' => true
        ]);

        // Запускаем Job напрямую
        $job = app(ProcessGamePhasesJob::class);
        $job->handle();

        $game->refresh();

        // Время должно быть скорректировано на текущее или близкое к нему
        $this->assertTrue($game->phase_started_at->lessThanOrEqualTo(now()->addSeconds(5)));
    }
}
