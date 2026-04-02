<?php

namespace Tests\Feature;

use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\Role;
use App\Events\GameUpdated;
use App\Http\Resources\GameResource;
use App\Jobs\ProcessGamePhasesJob;
use App\Models\Game;
use App\Models\GameAction;
use App\Models\GamePlayer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

class KomissarVisibilityTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function komissar_can_see_checked_player_role_after_night_processing()
    {
        Event::fake();

        // Создаем пользователей
        $komisarUser = User::factory()->create(['name' => 'Komissar User']);
        $targetUser = User::factory()->create(['name' => 'Target User']);

        // Создаем игру в ночной фазе
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
            'day_number' => 1,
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

        // Устанавливаем время начала фазы чтобы ProcessGamePhasesJob обработал игру
        $game->update(['phase_started_at' => now()->subSeconds(30)]);

        // Обрабатываем игру через ProcessGamePhasesJob
        $job = app(ProcessGamePhasesJob::class);

        // Используем рефлексию чтобы вызвать приватный метод processGamePhase
        $reflection = new \ReflectionClass($job);
        $method = $reflection->getMethod('processGamePhase');
        $method->setAccessible(true);

        $method->invoke($job, $game->fresh());

        // Проверяем что is_checked стал true
        $targetPlayer->refresh();
        $this->assertTrue($targetPlayer->is_checked);

        // Проверяем что отправлено событие GameUpdated
        Event::assertDispatched(GameUpdated::class);

        // Проверяем видимость роли для комиссара
        Auth::login($komisarUser);

        $gameResource = new GameResource($game->load(['players.user', 'creator']));
        $gameData = $gameResource->toArray(request());

        // Находим целевого игрока в ресурсе
        $targetInResource = collect($gameData['players'])->firstWhere('id', $targetPlayer->id);

        // Комиссар должен видеть роль проверенного игрока
        $this->assertEquals('mafia', $targetInResource['role']->value);
        $this->assertTrue($targetInResource['is_checked']);
    }

    #[Test]
    public function komissar_cannot_see_unchecked_player_role()
    {
        // Создаем пользователей
        $komisarUser = User::factory()->create(['name' => 'Komissar User']);
        $targetUser = User::factory()->create(['name' => 'Target User']);

        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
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
            'is_checked' => false, // НЕ проверен
        ]);

        // Проверяем видимость роли для комиссара
        Auth::login($komisarUser);

        $gameResource = new GameResource($game->load(['players.user', 'creator']));
        $gameData = $gameResource->toArray(request());

        // Находим целевого игрока в ресурсе
        $targetInResource = collect($gameData['players'])->firstWhere('id', $targetPlayer->id);

        // Комиссар НЕ должен видеть роль непроверенного игрока
        $this->assertNull($targetInResource['role']);
        $this->assertFalse($targetInResource['is_checked']);
    }

    #[Test]
    public function komissar_can_see_dead_player_role()
    {
        // Создаем пользователей
        $komisarUser = User::factory()->create(['name' => 'Komissar User']);
        $targetUser = User::factory()->create(['name' => 'Target User']);

        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::DAY,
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
            'is_alive' => false, // Мертв
            'is_checked' => false,
        ]);

        // Проверяем видимость роли для комиссара
        Auth::login($komisarUser);

        $gameResource = new GameResource($game->load(['players.user', 'creator']));
        $gameData = $gameResource->toArray(request());

        // Находим целевого игрока в ресурсе
        $targetInResource = collect($gameData['players'])->firstWhere('id', $targetPlayer->id);

        // Комиссар должен видеть роль мертвого игрока
        $this->assertEquals('mafia', $targetInResource['role']->value);
    }
}
