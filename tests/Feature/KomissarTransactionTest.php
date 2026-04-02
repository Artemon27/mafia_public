<?php

namespace Tests\Feature;

use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\Role;
use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Models\GameAction;
use App\Models\GamePlayer;
use App\Models\User;
use App\Services\Roles\KomissarRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class KomissarTransactionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function komissar_can_see_role_after_transaction_completes()
    {
        // Создаем пользователей
        $komisarUser = User::factory()->create(['name' => 'Komissar User']);
        $targetUser = User::factory()->create(['name' => 'Target User']);

        // Создаем игру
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

        // Симулируем обработку ночных действий (вне транзакции)
        $komisarRole = new KomissarRole();
        $komisarRole->processNightAction($game, $komisarPlayer, $targetPlayer);

        // Проверяем что is_checked стал true
        $targetPlayer->refresh();
        $this->assertTrue($targetPlayer->is_checked);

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
}
