<?php

namespace Tests\Feature;

use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\Role;
use App\Events\GameUpdated;
use App\Events\MessageSent;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;
use App\Services\GameService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GameStateUpdatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
    }

    #[Test]
    public function system_message_about_player_death_only_sends_message()
    {
        $user = User::factory()->create();
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::DAY
        ]);

        $gameService = app(GameService::class);

        // Отправляем системное сообщение о смерти игрока
        $gameService->sendSystemMessage($game, 'Ночью был застрелен Игрок_1 - Гражданин.');

        // Проверяем что отправлено только MessageSent (GameUpdated отправляется отдельно в ProcessGamePhasesJob)
        Event::assertDispatched(MessageSent::class);
        Event::assertNotDispatched(GameUpdated::class);
    }

    #[Test]
    public function system_message_about_player_joining_triggers_game_updated()
    {
        $user = User::factory()->create();
        $game = Game::factory()->create([
            'status' => GameStatus::WAITING
        ]);

        $gameService = app(GameService::class);

        // Отправляем системное сообщение о присоединении игрока
        $gameService->sendSystemMessage($game, 'Тестовый_Игрок присоединился к игре');

        // Проверяем что отправлены оба события
        Event::assertDispatched(MessageSent::class);
        Event::assertDispatched(GameUpdated::class);
    }

    #[Test]
    public function system_message_about_game_start_triggers_game_updated()
    {
        $user = User::factory()->create();
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS
        ]);

        $gameService = app(GameService::class);

        // Отправляем системное сообщение о начале игры
        $gameService->sendSystemMessage($game, 'Игра началась! Роли распределены.');

        // Проверяем что отправлены оба события
        Event::assertDispatched(MessageSent::class);
        Event::assertDispatched(GameUpdated::class);
    }

    #[Test]
    public function regular_system_message_does_not_trigger_game_updated()
    {
        $user = User::factory()->create();
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT
        ]);

        $gameService = app(GameService::class);

        // Отправляем обычное системное сообщение (не изменяющее состояние)
        $gameService->sendSystemMessage($game, 'Комиссар проверил Игрок_1.');

        // Проверяем что отправлено только MessageSent (GameUpdated теперь отправляется отдельно)
        Event::assertDispatched(MessageSent::class);
        Event::assertNotDispatched(GameUpdated::class);
    }
}
