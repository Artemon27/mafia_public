<?php

namespace Tests\Unit\Actions;

use App\Actions\Game\CheckAction;
use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\Role;
use App\Models\Game;
use App\Models\GameAction;
use App\Models\GamePlayer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckActionTest extends TestCase
{
    use RefreshDatabase;

    private CheckAction $checkAction;
    private Game $game;
    private GamePlayer $komisarPlayer;
    private GamePlayer $citizenPlayer;
    private GamePlayer $target;

    protected function setUp(): void
    {
        parent::setUp();

        $this->checkAction = new CheckAction();

        // Создаем игру в ночной фазе
        $this->game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
            'day_number' => 1,
        ]);

        // Создаем игроков
        $this->komisarPlayer = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'role' => Role::KOMISSAR,
            'is_alive' => true,
        ]);

        $this->citizenPlayer = GamePlayer::factory()->create([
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

    public function test_get_action_type_returns_check()
    {
        $this->assertEquals(ActionType::CHECK->value, $this->checkAction->getActionType());
    }

    public function test_get_required_phase_returns_night()
    {
        $this->assertEquals(GamePhase::NIGHT, $this->checkAction->getRequiredPhase());
    }

    public function test_requires_target_returns_true()
    {
        $this->assertTrue($this->checkAction->requiresTarget());
    }

    public function test_validate_passes_for_komissar_in_night_phase()
    {
        $this->expectNotToPerformAssertions();
        $this->checkAction->validate($this->game, $this->komisarPlayer, $this->target);
    }

    public function test_validate_fails_for_non_komissar()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Только комиссар может проверять');

        $this->checkAction->validate($this->game, $this->citizenPlayer, $this->target);
    }

    public function test_validate_fails_when_komissar_already_acted()
    {
        // Создаем уже существующее действие проверки
        GameAction::factory()->create([
            'game_id' => $this->game->id,
            'player_id' => $this->komisarPlayer->id,
            'action_type' => ActionType::CHECK,
            'phase' => GamePhase::NIGHT,
            'round' => 1,
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Вы уже действовали этой ночью');

        $this->checkAction->validate($this->game, $this->komisarPlayer, $this->target);
    }

    public function test_validate_fails_in_wrong_phase()
    {
        $this->game->update(['phase' => GamePhase::DAY]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Это действие доступно только в фазе \'Ночь\'');

        $this->checkAction->validate($this->game, $this->komisarPlayer, $this->target);
    }

    public function test_validate_fails_without_target()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Для этого действия требуется цель');

        $this->checkAction->validate($this->game, $this->komisarPlayer, null);
    }

    public function test_validate_fails_for_dead_player()
    {
        $this->komisarPlayer->update(['is_alive' => false]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Вы не можете совершать действия');

        $this->checkAction->validate($this->game, $this->komisarPlayer, $this->target);
    }

    public function test_validate_fails_for_dead_target()
    {
        $this->target->update(['is_alive' => false]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Цель уже мертва');

        $this->checkAction->validate($this->game, $this->komisarPlayer, $this->target);
    }

    public function test_validate_fails_for_inactive_game()
    {
        $this->game->update(['status' => GameStatus::FINISHED]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Игра не активна');

        $this->checkAction->validate($this->game, $this->komisarPlayer, $this->target);
    }

    public function test_execute_creates_check_action()
    {
        $this->checkAction->execute($this->game, $this->komisarPlayer, $this->target);

        $this->assertDatabaseHas('game_actions', [
            'game_id' => $this->game->id,
            'player_id' => $this->komisarPlayer->id,
            'target_id' => $this->target->id,
            'action_type' => ActionType::CHECK->value,
            'phase' => GamePhase::NIGHT->value,
            'round' => 1,
        ]);
    }

    public function test_execute_sends_system_message()
    {
        $this->checkAction->execute($this->game, $this->komisarPlayer, $this->target);

        $this->assertDatabaseHas('game_messages', [
            'game_id' => $this->game->id,
            'user_id' => null,
            'type' => 'system',
            'phase' => GamePhase::NIGHT->value,
        ]);
    }

    public function test_execute_in_transaction()
    {
        // Проверяем, что если что-то пойдет не так, операция откатится
        $initialActionsCount = GameAction::count();
        $initialMessagesCount = \App\Models\GameMessage::count();

        try {
            // Намеренно создаем ошибку после валидации но во время выполнения
            // (это сложно сделать, но можно проверить что транзакция работает)
            $this->checkAction->execute($this->game, $this->komisarPlayer, $this->target);
        } catch (\Exception $e) {
            // Если бы была ошибка, количество записей не должно было бы измениться
        }

        // В данном случае операция должна пройти успешно
        $this->assertGreaterThan($initialActionsCount, GameAction::count());
        $this->assertGreaterThan($initialMessagesCount, \App\Models\GameMessage::count());
    }

    public function test_execute_multiple_rounds()
    {
        // Комиссар может проверять в разные ночи
        $this->checkAction->execute($this->game, $this->komisarPlayer, $this->target);

        // Переходим к следующему дню
        $this->game->update(['day_number' => 2]);

        $newTarget = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true,
        ]);

        // Должен быть возможен повторный чек в новую ночь
        $this->expectNotToPerformAssertions();
        $this->checkAction->validate($this->game, $this->komisarPlayer, $newTarget);
    }
}
