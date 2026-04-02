<?php

namespace Tests\Feature;

use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\Role;
use App\Events\GameUpdated;
use App\Jobs\ProcessGamePhasesJob;
use App\Models\Game;
use App\Models\GameAction;
use App\Models\GamePlayer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TransactionBroadcastTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function game_updated_is_sent_after_transaction_for_night_actions()
    {
        Event::fake();

        // Создаем пользователей
        $komisarUser = User::factory()->create();
        $targetUser = User::factory()->create();

        // Создаем игру в ночной фазе
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
            'day_number' => 1,
            'phase_started_at' => now()->subSeconds(30), // Достаточно времени прошло
        ]);

        // Создаем игроков
        $komisarPlayer = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $komisarUser->id,
            'role' => Role::KOMISSAR,
            'is_alive' => true,
        ]);

        $targetPlayer = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $targetUser->id,
            'role' => Role::MAFIA,
            'is_alive' => true,
            'is_checked' => false,
        ]);

        // Комиссар проверяет цель
        GameAction::create([
            'game_id' => $game->id,
            'player_id' => $komisarPlayer->id,
            'target_id' => $targetPlayer->id,
            'action_type' => ActionType::CHECK,
            'phase' => GamePhase::NIGHT,
            'round' => 1,
            'performed_at' => now(),
        ]);

        // Проверяем что is_checked пока false
        $this->assertFalse($targetPlayer->fresh()->is_checked);

        // Запускаем ProcessGamePhasesJob
        $job = app(ProcessGamePhasesJob::class);

        // Используем рефлексию чтобы вызвать приватный метод processGamePhase
        $reflection = new \ReflectionClass($job);
        $method = $reflection->getMethod('processGamePhase');
        $method->setAccessible(true);

        $method->invoke($job, $game->id);

        // Проверяем что is_checked стал true (транзакция завершена)
        $targetPlayer->refresh();
        $this->assertTrue($targetPlayer->is_checked);

        // Проверяем что GameUpdated был отправлен (после транзакции)
        Event::assertDispatched(GameUpdated::class);
    }
}
