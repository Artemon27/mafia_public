<?php

namespace Tests\Unit\Jobs;

use PHPUnit\Framework\Attributes\Test;
use App\Jobs\ProcessGamePhasesJob;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameAction;
use App\Models\User;
use App\Enums\Role;
use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\GameMessage;

class ProcessGamePhasesJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_process_night_actions_with_kill_and_heal()
    {
        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
            'phase_started_at' => now()->subMinutes(10), // Достаточно времени прошло
            'day_number' => 1
        ]);

        // Создаем игроков
        $victim = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $mafia = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $doctor = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::DOCTOR,
            'is_alive' => true
        ]);

        // Создаем действия: мафия убивает жертву, доктор лечит жертву
        GameAction::create([
            'game_id' => $game->id,
            'player_id' => $mafia->id,
            'target_id' => $victim->id,
            'action_type' => ActionType::KILL,
            'phase' => GamePhase::NIGHT,
            'round' => 1,
            'performed_at' => now()
        ]);

        GameAction::create([
            'game_id' => $game->id,
            'player_id' => $doctor->id,
            'target_id' => $victim->id,
            'action_type' => ActionType::HEAL,
            'phase' => GamePhase::NIGHT,
            'round' => 1,
            'performed_at' => now()
        ]);

        // Выполняем job
        $job = app(ProcessGamePhasesJob::class);
        $job->handle();

        // Проверяем результат
        $victim->refresh();
        $this->assertTrue($victim->is_alive, 'Victim should be alive (healed)');

        // Проверяем что фаза сменилась
        $game->refresh();
        $this->assertEquals(GamePhase::DAY, $game->phase);
    }

    public function test_process_night_actions_with_double_kill()
    {
        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
            'phase_started_at' => now()->subMinutes(10),
            'day_number' => 1
        ]);

        // Создаем игроков
        $victim = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $mafia = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $maniac = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MANIAC,
            'is_alive' => true
        ]);

        $doctor = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::DOCTOR,
            'is_alive' => true
        ]);

        // Создаем действия: мафия и маньяк убивают жертву, доктор лечит (недостаточно)
        GameAction::create([
            'game_id' => $game->id,
            'player_id' => $mafia->id,
            'target_id' => $victim->id,
            'action_type' => ActionType::KILL,
            'phase' => GamePhase::NIGHT,
            'round' => 1,
            'performed_at' => now()
        ]);

        GameAction::create([
            'game_id' => $game->id,
            'player_id' => $maniac->id,
            'target_id' => $victim->id,
            'action_type' => ActionType::STAB,
            'phase' => GamePhase::NIGHT,
            'round' => 1,
            'performed_at' => now()
        ]);

        GameAction::create([
            'game_id' => $game->id,
            'player_id' => $doctor->id,
            'target_id' => $victim->id,
            'action_type' => ActionType::HEAL,
            'phase' => GamePhase::NIGHT,
            'round' => 1,
            'performed_at' => now()
        ]);

        // Выполняем job
        $job = app(ProcessGamePhasesJob::class);
        $job->handle();

        // Проверяем результат: 2 атаки vs 1 лечение = смерть
        $victim->refresh();
        $this->assertFalse($victim->is_alive, 'Victim should be dead (2 kills vs 1 heal)');
        $this->assertEquals(ActionType::KILLED_BY_MAFIA_AND_MANIAC, $victim->elimination_reason);
    }

    #[Test]
    public function it_prevents_race_condition_with_row_locking()
    {
        // Создаем игру в процессе
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::EVENING,
            'phase_started_at' => now()->subSeconds(35), // Превышаем максимальное время фазы
            'day_number' => 1,
            'nominated_player_id' => null
        ]);

        // Создаем игроков
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $player1 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $user1->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $player2 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $user2->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        // Номинируем игрока
        $game->update(['nominated_player_id' => $player1->id]);

        // Создаем голос за казнь
        GameAction::factory()->create([
            'game_id' => $game->id,
            'player_id' => $player2->id,
            'target_id' => $player1->id,
            'action_type' => ActionType::EXECUTE,
            'phase' => GamePhase::EVENING,
            'round' => 1
        ]);

        // Симулируем два параллельных джоба
        $job1 = app(ProcessGamePhasesJob::class);
        $job2 = app(ProcessGamePhasesJob::class);

        // Запускаем первый джоб
        $job1->handle();

        // Проверяем что игрок был казнен
        $player1->refresh();
        $this->assertFalse($player1->is_alive);

        // Запускаем второй джоб (имитируем race condition)
        $job2->handle();

        // Проверяем что не было дублирования сообщений
        $systemMessages = GameMessage::where('game_id', $game->id)
            ->where('type', 'system')
            ->where('message', 'like', '%казнен%')
            ->count();

        // Должно быть только одно сообщение о казни
        $this->assertEquals(1, $systemMessages, 'Should have only one execution message, not duplicated');

        // Проверяем что игра завершилась только один раз
        $game->refresh();
        $this->assertEquals('finished', $game->status->value);
        $this->assertNotNull($game->winner);
    }
}
