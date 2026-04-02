<?php

namespace Tests\Unit\Services;

use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\GameType;
use App\Enums\Role;
use App\Models\Game;
use App\Models\User;
use App\Services\GameService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RoleSelectionTest extends TestCase
{
    use RefreshDatabase;

    private GameService $gameService;
    private User $user1;
    private User $user2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gameService = app(GameService::class);
        $this->user1 = User::factory()->create();
        $this->user2 = User::factory()->create();
    }

    #[Test]
    public function game_starts_with_role_selection_when_choose_role_enabled()
    {
        $game = Game::factory()->create([
            'creator_id' => $this->user1->id,
            'choose_role' => true,
            'game_type' => GameType::CLASSIC,
            'max_players' => 8,
            'current_players' => 2,
            'status' => GameStatus::WAITING,
        ]);

        // Добавляем игроков
        $this->gameService->joinGame($game, $this->user1);
        $this->gameService->joinGame($game, $this->user2);

        // Начинаем игру
        $this->gameService->startGame($game);

        $game->refresh();

        $this->assertEquals(GamePhase::ROLE_SELECTION, $game->phase);
        $this->assertNotNull($game->settings['available_roles']);
        $this->assertEmpty($game->settings['selected_roles']);
    }

    #[Test]
    public function player_can_select_role_card()
    {
        $game = Game::factory()->create([
            'creator_id' => $this->user1->id,
            'choose_role' => true,
            'phase' => GamePhase::ROLE_SELECTION,
            'status' => GameStatus::IN_PROGRESS,
            'settings' => [
                'available_roles' => ['citizen', 'mafia', 'doctor'],
                'selected_roles' => []
            ]
        ]);

        $player1 = $game->players()->create([
            'user_id' => $this->user1->id,
            'role' => Role::UNASSIGNED,
            'is_alive' => true,
            'is_bot' => false,
            'joined_at' => now(),
        ]);

        // Игрок выбирает карту
        $this->gameService->selectRoleCard($game, $this->user1, 1);

        $player1->refresh();
        $game->refresh();

        $this->assertEquals(Role::MAFIA, $player1->role);
        $this->assertEquals(1, $game->settings['selected_roles'][$player1->id]);
    }

    #[Test]
    public function cannot_select_already_taken_card()
    {
        $game = Game::factory()->create([
            'phase' => GamePhase::ROLE_SELECTION,
            'status' => GameStatus::IN_PROGRESS,
            'settings' => [
                'available_roles' => ['citizen', 'mafia', 'doctor'],
                'selected_roles' => [1 => 0] // Первая карта уже выбрана игроком с ID 1
            ]
        ]);

        $player = $game->players()->create([
            'user_id' => $this->user1->id,
            'role' => Role::UNASSIGNED,
            'is_alive' => true,
            'is_bot' => false,
            'joined_at' => now(),
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Эта карта уже выбрана');

        $this->gameService->selectRoleCard($game, $this->user1, 0);
    }

    #[Test]
    public function cannot_select_card_twice()
    {
        $game = Game::factory()->create([
            'phase' => GamePhase::ROLE_SELECTION,
            'status' => GameStatus::IN_PROGRESS,
            'settings' => [
                'available_roles' => ['citizen', 'mafia', 'doctor'],
                'selected_roles' => []
            ]
        ]);

        $player = $game->players()->create([
            'user_id' => $this->user1->id,
            'role' => Role::UNASSIGNED,
            'is_alive' => true,
            'is_bot' => false,
            'joined_at' => now(),
        ]);

        // Первый выбор
        $this->gameService->selectRoleCard($game, $this->user1, 0);

        // Второй выбор должен вызвать ошибку
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Вы уже выбрали роль');

        $this->gameService->selectRoleCard($game, $this->user1, 1);
    }

    #[Test]
    public function game_proceeds_to_night_when_all_players_selected()
    {
        $game = Game::factory()->create([
            'phase' => GamePhase::ROLE_SELECTION,
            'status' => GameStatus::IN_PROGRESS,
            'current_players' => 2,
            'settings' => [
                'available_roles' => ['citizen', 'mafia'],
                'selected_roles' => []
            ]
        ]);

        $player1 = $game->players()->create([
            'user_id' => $this->user1->id,
            'role' => Role::UNASSIGNED,
            'is_alive' => true,
            'is_bot' => false,
            'joined_at' => now(),
        ]);

        $player2 = $game->players()->create([
            'user_id' => $this->user2->id,
            'role' => Role::UNASSIGNED,
            'is_alive' => true,
            'is_bot' => false,
            'joined_at' => now(),
        ]);

        // Первый игрок выбирает
        $this->gameService->selectRoleCard($game, $this->user1, 0);
        $game->refresh();
        $this->assertEquals(GamePhase::ROLE_SELECTION, $game->phase);

        // Второй игрок выбирает - игра должна перейти в ночную фазу
        $this->gameService->selectRoleCard($game, $this->user2, 1);
        $game->refresh();

        $this->assertEquals(GamePhase::NIGHT, $game->phase);
        $this->assertCount(2, $game->settings['selected_roles']);
    }
}
