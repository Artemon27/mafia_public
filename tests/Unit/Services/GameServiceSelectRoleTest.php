<?php

namespace Tests\Unit\Services;

use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\GameType;
use App\Enums\Role;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;
use App\Services\GameService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GameServiceSelectRoleTest extends TestCase
{
    use RefreshDatabase;

    private GameService $gameService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gameService = app(GameService::class);
    }

    #[Test]
    public function it_can_select_role_card_successfully()
    {
        // Создаем игру с выбором ролей
        $creator = User::factory()->create();
        $player = User::factory()->create();

        $game = Game::factory()->create([
            'creator_id' => $creator->id,
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::ROLE_SELECTION,
            'current_players' => 2,
            'max_players' => 8,
            'choose_role' => true,
            'settings' => [
                'available_roles' => [
                    0 => 'citizen',
                    1 => 'mafia',
                    2 => 'doctor',
                    3 => 'maniac',
                ],
                'selected_roles' => [], // Пустой массив - никто еще не выбрал
            ]
        ]);

        // Создаем игроков
        $gamePlayer = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $player->id,
            'role' => Role::UNASSIGNED,
        ]);

        // Тестируем выбор карты
        $cardIndex = 1; // Выбираем карту с индексом 1 (mafia)

        $selectedRole = $this->gameService->selectRoleCard($game, $player, $cardIndex);

        // Проверяем результат
        $this->assertEquals('mafia', $selectedRole);

        // Проверяем, что игрок получил правильную роль
        $gamePlayer->refresh();
        $this->assertEquals(Role::MAFIA, $gamePlayer->role);
        $this->assertEquals(Role::MAFIA, $gamePlayer->start_role);

        // Проверяем, что выбор сохранился в настройках игры
        $game->refresh();
        $selectedRoles = $game->settings['selected_roles'] ?? [];
        $this->assertArrayHasKey($gamePlayer->id, $selectedRoles);
        $this->assertEquals($cardIndex, $selectedRoles[$gamePlayer->id]);
    }

    #[Test]
    public function it_prevents_selecting_already_taken_card()
    {
        $creator = User::factory()->create();
        $player1 = User::factory()->create();
        $player2 = User::factory()->create();

        $game = Game::factory()->create([
            'creator_id' => $creator->id,
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::ROLE_SELECTION,
            'current_players' => 2,
            'max_players' => 8,
            'choose_role' => true,
            'settings' => [
                'available_roles' => [
                    0 => 'citizen',
                    1 => 'mafia',
                    2 => 'doctor',
                    3 => 'maniac',
                ],
                'selected_roles' => [
                    999 => 1, // Карта с индексом 1 уже выбрана другим игроком
                ],
            ]
        ]);

        $gamePlayer = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $player2->id,
            'role' => Role::UNASSIGNED,
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Эта карта уже выбрана');

        $this->gameService->selectRoleCard($game, $player2, 1);
    }

    #[Test]
    public function it_prevents_double_selection_by_same_player()
    {
        $creator = User::factory()->create();
        $player = User::factory()->create();

        $game = Game::factory()->create([
            'creator_id' => $creator->id,
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::ROLE_SELECTION,
            'current_players' => 1,
            'max_players' => 8,
            'choose_role' => true,
            'settings' => [
                'available_roles' => [
                    0 => 'citizen',
                    1 => 'mafia',
                    2 => 'doctor',
                    3 => 'maniac',
                ],
                'selected_roles' => [],
            ]
        ]);

        $gamePlayer = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $player->id,
            'role' => Role::UNASSIGNED,
        ]);

        // Первый выбор должен пройти успешно
        $selectedRole = $this->gameService->selectRoleCard($game, $player, 1);
        $this->assertEquals('mafia', $selectedRole);

        // Второй выбор должен вызвать исключение
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Вы уже выбрали роль');

        $this->gameService->selectRoleCard($game, $player, 2);
    }

    #[Test]
    public function it_fails_when_game_is_not_in_role_selection_phase()
    {
        $creator = User::factory()->create();
        $player = User::factory()->create();

        $game = Game::factory()->create([
            'creator_id' => $creator->id,
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::DAY, // Неправильная фаза
            'current_players' => 1,
            'max_players' => 8,
            'choose_role' => true,
        ]);

        $gamePlayer = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $player->id,
            'role' => Role::UNASSIGNED,
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Выбор ролей сейчас недоступен');

        $this->gameService->selectRoleCard($game, $player, 1);
    }
}
