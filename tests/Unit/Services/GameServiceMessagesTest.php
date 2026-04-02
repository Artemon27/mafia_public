<?php

use App\Models\Game;
use App\Models\User;
use App\Models\GamePlayer;
use App\Enums\Role;
use App\Enums\GameStatus;
use App\Enums\GamePhase;
use App\Services\GameService;
use App\Managers\ActionManager;
use App\Services\GameMessageService;

test('sendGameStartMessages uses start_role from database', function () {
    // Создаем мок-сервисы
    $actionManager = $this->createMock(ActionManager::class);
    $messageService = $this->createMock(GameMessageService::class);

    $gameService = app(GameService::class);

    // Создаем игру и игроков
    $game = Game::factory()->create([
        'status' => GameStatus::IN_PROGRESS,
        'phase' => GamePhase::DAY,
    ]);

    $users = User::factory()->count(4)->create();

    // Создаем игроков с назначенными ролями
    $players = collect([
        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $users[0]->id,
            'role' => Role::MAFIA,
            'start_role' => Role::MAFIA,
        ]),
        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $users[1]->id,
            'role' => Role::CITIZEN,
            'start_role' => Role::CITIZEN,
        ]),
        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $users[2]->id,
            'role' => Role::CITIZEN,
            'start_role' => Role::CITIZEN,
        ]),
        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $users[3]->id,
            'role' => Role::CITIZEN,
            'start_role' => Role::CITIZEN,
        ]),
    ]);

    // Проверяем, что системное сообщение содержит правильное количество ролей
    $messageService->expects($this->once())
        ->method('createSystemMessage')
        ->with(
            game: $game,
            message: $this->logicalAnd(
                $this->stringContains('Мафиози: 1'),
                $this->stringContains('Граждан: 3')
            ),
            isPrivate: true,
            replyToUserId: null
        );

    // Проверяем, что персональные сообщения отправляются для каждого игрока
    $messageService->expects($this->exactly(4))
        ->method('createSystemMessage')
        ->with(
            gameId: $game->id,
            userId: $this->anything(),
            message: $this->stringContains('Ваша роль:'),
            type: 'system',
            expectedPhase: $game->phase,
            isPrivate: true,
            replyToUserId: null
        );

    // Вызываем метод
    $gameService->sendGameStartMessages($game);
});

test('sendGameStartMessages handles different role distributions', function () {
    // Создаем мок-сервисы
    $actionManager = $this->createMock(ActionManager::class);
    $messageService = $this->createMock(GameMessageService::class);

    $gameService = app(GameService::class);

    // Создаем игру
    $game = Game::factory()->create([
        'status' => GameStatus::IN_PROGRESS,
        'phase' => GamePhase::DAY,
    ]);

    $users = User::factory()->count(8)->create();

    // Создаем игроков с полным набором ролей для 8 игроков
    GamePlayer::factory()->create([
        'game_id' => $game->id,
        'user_id' => $users[0]->id,
        'role' => Role::MAFIA,
        'start_role' => Role::MAFIA,
    ]);
    GamePlayer::factory()->create([
        'game_id' => $game->id,
        'user_id' => $users[1]->id,
        'role' => Role::MAFIA,
        'start_role' => Role::MAFIA,
    ]);
    GamePlayer::factory()->create([
        'game_id' => $game->id,
        'user_id' => $users[2]->id,
        'role' => Role::MANIAC,
        'start_role' => Role::MANIAC,
    ]);
    GamePlayer::factory()->create([
        'game_id' => $game->id,
        'user_id' => $users[3]->id,
        'role' => Role::DOCTOR,
        'start_role' => Role::DOCTOR,
    ]);
    GamePlayer::factory()->create([
        'game_id' => $game->id,
        'user_id' => $users[4]->id,
        'role' => Role::KOMISSAR,
        'start_role' => Role::KOMISSAR,
    ]);

    // Остальные граждане
    for ($i = 5; $i < 8; $i++) {
        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $users[$i]->id,
            'role' => Role::CITIZEN,
            'start_role' => Role::CITIZEN,
        ]);
    }

    // Проверяем, что сообщение содержит все роли
    $messageService->expects($this->once())
        ->method('createSystemMessage')
        ->with(
            game: $game,
            message: $this->logicalAnd(
                $this->stringContains('Мафиози: 2'),
                $this->stringContains('Маньяк: 1'),
                $this->stringContains('Доктор: 1'), 
                $this->stringContains('Комиссар: 1'),
                $this->stringContains('Граждан: 3')
            ),
            isPrivate: true,
            replyToUserId: null
        );

    // Вызываем метод
    $gameService->sendGameStartMessages($game);
});
