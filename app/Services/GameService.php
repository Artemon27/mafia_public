<?php

namespace App\Services;

use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\GameType;
use App\Enums\MessageType;
use App\Enums\Role;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GameMessage;
use App\Models\GamePlayer;
use App\Models\User;
use App\Managers\ActionManager;
use App\Managers\RoleManager;
use App\Services\GameEventService;
use App\Services\GameMessageService;
use App\Services\GameBroadcastService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GameService
{
    public function __construct(
        private ActionManager $actionManager,
        private GameMessageService $messageService,
        private GameBroadcastService $broadcastService
    ) {}
    public function createGame(array $data, User $creator): Game
    {
        return DB::transaction(function () use ($data, $creator) {
            $gameType = $data['game_type'];

            $settings = [];

            // Добавляем настройки кастомных ролей если это кастомная игра
            if ($gameType === GameType::CUSTOM) {
                $settings['custom_roles'] = [
                    'mafia_count' => $data['mafia_count'] ?? 0,
                    'maniac_count' => $data['maniac_count'] ?? 0,
                    'doctor_count' => $data['doctor_count'] ?? 0,
                    'komissar_enabled' => $data['komissar_enabled'] ?? false,
                    'sergeant_enabled' => $data['sergeant_enabled'] ?? false,
                ];
            }

            $game = Game::create([
                'name' => $data['name'],
                'game_type' => $gameType,
                'with_bots' => $data['with_bots'],
                'choose_role' => $data['choose_role'],
                'max_players' => $data['max_players'],
                'creator_id' => $creator->id,
                'current_players' => 0,
                'phase' => GamePhase::LOBBY,
                'day_number' => 0,
                'revision' => 0,
                'status' => GameStatus::WAITING,
                'settings' => empty($settings) ? null : $settings,
                'created_at' => now(),
            ]);

            // Автоматически добавляем создателя в игру
            $this->joinGame($game, $creator);

            // $this->broadcastService->broadcastGameUpdate($game);

            return $game;
        });
    }

    public function joinGame(Game $game, User $user): GamePlayer
    {
        $player = $this->addPlayerToGame($game, $user, false, "{$user->name} присоединился к игре");
        return $player;
    }

    public function addBotToGame(Game $game, bool $autoStart = false): GamePlayer
    {
        if (!$game->with_bots) {
            throw new \Exception('Игра не поддерживает ботов');
        }

        // Создаем нового пользователя-бота ВНЕ транзакции
        while (true) {
            $botName = 'Бот_' . rand(1000, 9999);
            $botUser = User::firstOrCreate([
                'email' => $botName . '@bot.local'
            ], [
                'name' => $botName,
                'password' => bcrypt('botpassword'),
                'email_verified_at' => now(),
            ]);

            if (!$game->players()->where('user_id', $botUser->id)->exists()) {
                break;
            }
        }

        $player = $this->addPlayerToGame($game, $botUser, $autoStart, "В игру добавлен {$botUser->name}");

        return $player;
    }

    /**
     * Общая функция добавления игрока в игру
     */
    private function addPlayerToGame(Game $game, User $user, bool $autoStart = false, ?string $systemMessage = null): GamePlayer
    {
        if ($game->status !== GameStatus::WAITING) {
            throw new \Exception('Нельзя присоединиться к игре, которая уже началась');
        }

        if ($game->current_players >= $game->max_players) {
            throw new \Exception('Игра заполнена');
        }

        $gameStarted = false;
        $sentMessage = null;

        $player = DB::transaction(function () use ($game, $user, $autoStart, $systemMessage, &$gameStarted, &$sentMessage) {
            // КРИТИЧЕСКИ ВАЖНО: Блокируем строку игры для атомарной проверки
            $lockedGame = Game::lockForUpdate()->find($game->id);

            if (!$lockedGame) {
                throw new \Exception('Игра не найдена');
            }

            // Повторная проверка после блокировки - защита от race condition
            if ($lockedGame->status !== GameStatus::WAITING) {
                throw new \Exception('Нельзя присоединиться к игре, которая уже началась');
            }

            if ($lockedGame->current_players >= $lockedGame->max_players) {
                throw new \Exception('Игра заполнена');
            }

            // Проверяем, что игрок еще не в этой игре
            if ($lockedGame->players()->where('user_id', $user->id)->exists()) {
                throw new \Exception('Вы уже в этой игре');
            }

            $player = GamePlayer::create([
                'game_id' => $lockedGame->id,
                'user_id' => $user->id,
                'role' => Role::UNASSIGNED, // Роль будет назначена при старте игры
                'is_alive' => true,
                'is_bot' => $user->email && str_contains($user->email, '@bot.local'),
                'joined_at' => now(),
            ]);

            $positionsTable = $game->sortedPlayersTable()->pluck('id')->toArray();
            Log::info('[addPlayerToGame] positionsTable:', $positionsTable);
            // Атомарно обновляем счетчик игроков
            $lockedGame->increment('current_players');
            $lockedGame->increment('revision');
            // Отправляем системное сообщение, если передано
            if ($systemMessage) {
                $sentMessage = $this->messageService->sendSystemMessage($lockedGame, $systemMessage);
                $this->broadcastService->broadcastNewPlayerJoined($lockedGame, $player, $positionsTable);
            }

            // Автозапуск игры если все места заняты (используем свежее значение)
            $lockedGame->refresh();
            if ($autoStart && $lockedGame->current_players >= $lockedGame->max_players) {
                Log::info("Auto-starting game {$lockedGame->name} with {$lockedGame->current_players} players");

                // Используем общую логику старта игры
                $this->startGame($lockedGame);
                $gameStarted = true;
            } else {
                // Если игра не запускается и сообщение не отправлялось, отправляем обновление
                if (!$sentMessage) {
                    // $this->broadcastService->broadcastGameUpdate($lockedGame);
                }
            }

            Log::info("Added {$user->name} to game {$lockedGame->name} ({$lockedGame->current_players}/{$lockedGame->max_players})");

            return $player;
        });

        // Обновляем игру для получения актуального состояния
        $game->refresh();

        return $player;
    }

    public function startGame(Game $game): void
    {
        if ($game->status !== GameStatus::WAITING) {
            throw new \Exception('Игра уже запущена');
        }

        if ($game->current_players < 4) {
            throw new \Exception('Минимум 4 игрока для начала игры');
        }

        $game->update([
            'phase' => GamePhase::STARTING,
            'day_number' => 0,
            'total_players' => $game->current_players,
            'phase_started_at' => now(),
            'started_at' => now(),
        ]);
    }

    public function sendMessage(Game $game, User $user, string $message, bool $isPrivate = false, ?int $replyToUserId = null): ?GameEvent
    {
        $player = $game->players()->where('user_id', $user->id)->first();

        if ($isPrivate) {
            $this->messageService->sendLobbyMessage($user, $message, MessageType::LOBBY, $isPrivate, $replyToUserId);

            return null;
        }

        if (!$player || !$player->is_alive) {
            throw new \Exception('Вы не можете отправлять сообщения');
        }
        
        if ($game->status === GameStatus::WAITING) {
            $this->messageService->sendGameMessage($game, $user, $message, MessageType::CHAT, $replyToUserId);

            return null;
        }

        // Создаём событие сообщения вместо прямого создания
        $eventService = app(GameEventService::class);

        return $eventService->createMessageEvent(
            game: $game,
            player: $player,
            message: $message,
            type: MessageType::CHAT,
            replyToUserId: $replyToUserId
        );
    }

    public function performAction(Game $game, User $user, ActionType $actionType, ?int $targetId = null): GameEvent
    {
        $player = $game->players()->where('user_id', $user->id)->first();

        if (!$player || !$player->is_alive) {
            throw new \Exception('Вы не можете совершать действия');
        }

        $target = $targetId ? GamePlayer::find($targetId) : null;
        $action = $this->actionManager->getAction($actionType);

        if (!$action) {
            throw new \Exception('Неизвестный тип действия');
        }

        $action->validate($game, $player, $target);
        $eventService = app(GameEventService::class);
        $event = $eventService->createPlayerActionEvent($game, $player, $actionType, $target);

        return $event;
    }

    /**
     * Вычисляет количество ролей для игры
     */
    public function calculateRoleDistribution(int $playerCount, GameType $gameType, ?array $customSettings = null): array
    {
        return match ($gameType) {
            GameType::CLASSIC => $this->calculateClassicRoles($playerCount),
            GameType::CUSTOM => $this->calculateCustomRoles($playerCount, $customSettings),
            // Можно добавить другие типы игр
            default => $this->calculateClassicRoles($playerCount),
        };
    }

    /**
     * Расчет ролей для классической игры
     */
    private function calculateClassicRoles(int $playerCount): array
    {
        $doctorCount = $playerCount >= 8 ? 1 : 0;
        $mafiaCount = (int) max(1, floor($playerCount / 4));
        $maniacCount = $playerCount >= 6 ? 1 : 0;
        $komissarCount = $playerCount >= 8 ? 1 : 0;
        $sergeantCount = $playerCount >= 15 ? 1 : 0;
        $citizenCount = $playerCount - $mafiaCount - $maniacCount - $doctorCount - $komissarCount - $sergeantCount;

        return [
            'mafia' => $mafiaCount,
            'maniac' => $maniacCount,
            'doctor' => $doctorCount,
            'komissar' => $komissarCount,
            'sergeant' => $sergeantCount,
            'citizen' => $citizenCount,
        ];
    }

    /**
     * Расчет ролей для кастомной игры на основе настроек
     */
    private function calculateCustomRoles(int $playerCount, ?array $customSettings = null): array
    {
        if (!$customSettings) {
            return $this->calculateClassicRoles($playerCount);
        }

        $mafiaCount = $customSettings['mafia_count'] ?? 0;
        $maniacCount = $customSettings['maniac_count'] ?? 0;
        $doctorCount = $customSettings['doctor_count'] ?? 0;
        $komissarCount = $customSettings['komissar_enabled'] ? 1 : 0;
        $sergeantCount = $customSettings['sergeant_enabled'] ? 1 : 0;

        $citizenCount = $playerCount - $mafiaCount - $maniacCount - $doctorCount - $komissarCount - $sergeantCount;

        return [
            'mafia' => $mafiaCount,
            'maniac' => $maniacCount,
            'doctor' => $doctorCount,
            'komissar' => $komissarCount,
            'sergeant' => $sergeantCount,
            'citizen' => $citizenCount,
        ];
    }

    public function assignRoles(Game $game): void
    {
        $players = $game->players()->get();
        $playerCount = $game->total_players;
        $gameType = $game->game_type;
        $customSettings = $game->settings['custom_roles'] ?? null;

        // Получаем распределение ролей
        $roleDistribution = $this->calculateRoleDistribution($playerCount, $gameType, $customSettings);

        // Создаем массив ролей
        $roles = array_merge(
            array_fill(0, $roleDistribution['mafia'], Role::MAFIA),
            array_fill(0, $roleDistribution['maniac'], Role::MANIAC),
            array_fill(0, $roleDistribution['doctor'], Role::DOCTOR),
            array_fill(0, $roleDistribution['komissar'], Role::KOMISSAR),
            array_fill(0, $roleDistribution['citizen'], Role::CITIZEN),
            array_fill(0, $roleDistribution['sergeant'], Role::SERGEANT)
        );

        shuffle($roles);
        // $roles[] = Role::SERGEANT;
        // $sergeantIndex = 0;
        // $lastIndex = count($roles) - 1;

        foreach ($players as $index => $player) {
            // if ($player->user_id === 2) {
            //     $player->update([
            //         'role' => Role::SERGEANT,
            //         'start_role' => Role::SERGEANT, // Сохраняем начальную роль
            //     ]);
            //     $sergeantIndex = $index;
            //     continue;
            // }
            // if ($index === $lastIndex) {
            //     $player->update([
            //         'role' => $roles[$sergeantIndex],
            //         'start_role' => $roles[$sergeantIndex], // Сохраняем начальную роль
            //     ]);
            //     continue;
            // }
            $player->update([
                'role' => $roles[$index],
                'start_role' => $roles[$index], // Сохраняем начальную роль
            ]);
        }
    }

    /**
     * Отправляет детальные сообщения о начале игры
     */
    public function sendGameStartMessages(Game $game): void
    {
        // Получаем распределение ролей одним запросом к БД
        $playesRoles = $game->players()
            ->groupBy('start_role')
            ->selectRaw('start_role, COUNT(*) as count')
            ->get();
        $roleInfo = [];

        foreach ($playesRoles as $playesRole) {
            $roleInfo[] = "{$playesRole->start_role->getPluralDisplayName()}: {$playesRole->count}";
        }
        // Общее сообщение о начале игры
        $generalMessage = 'Игра началась! Роли распределены.' . PHP_EOL .
            'Состав игры: ' . implode(', ', $roleInfo);

        $this->messageService->sendSystemMessage($game, $generalMessage);

        // Получаем игроков для персональных сообщений (отдельный запрос)
        $players = $game->players()->with('user')->get();
        $roleManager = app(RoleManager::class);

        // Отправляем индивидуальные сообщения игрокам об их ролях
        foreach ($players as $player) {
            $personalMessage = "Ваша роль: {$player->start_role->getDisplayName()}" . PHP_EOL . $player->start_role->getDescription();

            // Отправляем приватное сообщение игроку
            $this->messageService->sendSystemMessage($game, $personalMessage, true, $player->user_id);
            $this->broadcastService->broadcastGameRole($game, $player->user_id, $player->id, $player->start_role);

            foreach ($players as $otherPlayer) {
                if ($otherPlayer->id !== $player->id) {
                    if ($roleManager->canSeePlayerRole($player, $otherPlayer)) {
                        $this->broadcastService->broadcastGameRole($game, $player->user_id, $otherPlayer->id, $otherPlayer->role);
                    }
                }
            }
        }
    }

    public function sendRoleSelectionMessages(Game $game): void
    {
        // Подготавливаем роли для игры (но не назначаем их игрокам)
        $this->prepareRoleCards($game);

        $generalMessage = 'Выбор ролей! У вас есть 15 секунд, чтобы выбрать карточку с ролью.' . PHP_EOL .
            'Кликните на карточку, которую хотите взять. Если не выберете, роль будет назначена случайно.';

        $this->messageService->sendSystemMessage($game, $generalMessage);
        $selectedRoles = (array)($game->settings['selected_roles'] ?? []);
        $takenCards = array_values($selectedRoles);
        $this->broadcastService->broadcastGameRoleSelection($game, $takenCards);
    }

    public function prepareRoleCards(Game $game): void
    {
        $playerCount = $game->total_players;
        // Получаем настройки игры
        $gameType = $game->game_type;
        $customSettings = $game->settings['custom_roles'] ?? null;

        // Получаем распределение ролей
        $roleDistribution = $this->calculateRoleDistribution($playerCount, $gameType, $customSettings);

        // Создаем массив ролей и сохраняем в settings игры
        $roles = array_merge(
            array_fill(0, $roleDistribution['mafia'], Role::MAFIA->value),
            array_fill(0, $roleDistribution['maniac'], Role::MANIAC->value),
            array_fill(0, $roleDistribution['doctor'], Role::DOCTOR->value),
            array_fill(0, $roleDistribution['komissar'], Role::KOMISSAR->value),
            array_fill(0, $roleDistribution['citizen'], Role::CITIZEN->value),
            array_fill(0, $roleDistribution['sergeant'], Role::SERGEANT->value)
        );

        shuffle($roles);

        // Сохраняем доступные роли в settings игры
        $settings = $game->settings ?? [];
        $settings['available_roles'] = $roles;
        $settings['selected_roles'] = []; // Пустой массив для отслеживания выбранных ролей (player_id => card_index)

        $game->update(['settings' => $settings]);
    }

    public function selectRoleCard(Game $game, User $user, int $cardIndex): string
    {
        if ($game->phase !== GamePhase::ROLE_SELECTION) {
            throw new \Exception('Выбор ролей сейчас недоступен');
        }

        $player = $game->players()->where('user_id', $user->id)->first();

        if (!$player) {
            throw new \Exception('Вы не участвуете в этой игре');
        }

        $role = Role::UNASSIGNED;

        DB::transaction(function () use ($game, $player, $cardIndex, &$role) {
            $lockedGame = Game::lockForUpdate()->where('id', $game->id)->first();
            $settings = $lockedGame->settings ?? [];
            $availableRoles = $settings['available_roles'] ?? [];
            $selectedRoles = (array)($settings['selected_roles'] ?? []);

            // Проверяем, что игрок еще не выбрал карту
            if (isset($selectedRoles[$player->id])) {
                throw new \Exception('Вы уже выбрали роль');
            }
            // Проверяем валидность индекса карты
            if ($cardIndex < 0 || $cardIndex >= count($availableRoles)) {
                throw new \Exception('Неверный индекс карты');
            }

            // Проверяем, что карта не занята
            if (in_array($cardIndex, array_values($selectedRoles))) {
                throw new \Exception('Эта карта уже выбрана');
            }

            $role = Role::from($availableRoles[$cardIndex]);
            $selectedRoles[$player->id] = $cardIndex;

            // Назначаем роль игроку
            $player->update([
                'role' => $role,
                'start_role' => $role,
            ]);

            $settings['selected_roles'] = $selectedRoles;
            $lockedGame->update(['settings' => $settings]);

            // Отправляем сообщение о выборе роли
            //$this->messageService->sendSystemMessage($lockedGame, "{$player->user->name} выбрал роль");
            // $this->broadcastService->broadcastGameUpdate($game);
        });

        return $role->value;
    }

    public function completeRoleSelection(Game $game, bool $transitionToNextPhase = true): void
    {
        // Назначаем роли игрокам, которые не выбрали
        $settings = $game->settings ?? [];
        $availableRoles = $settings['available_roles'] ?? [];
        $selectedRoles = (array)($settings['selected_roles'] ?? []);
        $players = $game->players()->get();

        foreach ($players as $player) {
            if (!isset($selectedRoles[$player->id])) {
                // Находим первую доступную роль (не выбранную)
                $takenCardIndexes = array_values($selectedRoles);
                $availableIndexes = array_diff(array_keys($availableRoles), $takenCardIndexes);

                if (!empty($availableIndexes)) {
                    $randomIndex = array_values($availableIndexes)[0];
                    $role = Role::from($availableRoles[$randomIndex]);

                    $player->update([
                        'role' => $role,
                        'start_role' => $role,
                    ]);

                    $selectedRoles[$player->id] = $randomIndex;
                }
            }
        }

        // Обновляем settings с финальными выборами
        $settings['selected_roles'] = $selectedRoles;
        $game->update(['settings' => $settings]);

        // Переходим к ночной фазе, если нужно
        if ($transitionToNextPhase) {
            $game->update([
                'phase' => GamePhase::NIGHT,
                'phase_started_at' => now(),
            ]);
        }

        $this->messageService->sendSystemMessage($game, 'Выбор ролей завершен! Начинается ночная фаза.');
        $this->sendGameStartMessages($game);
    }

    /**
     * Обрабатывает смерть игрока и отправляет необходимые сообщения
     */
    public function eliminatePlayer(Game $game, GamePlayer $player, ActionType $eliminationType): void
    {
        // Убиваем игрока
        $player->eliminate($eliminationType);
        $this->broadcastService->broadcastEliminatePlayer($game, $player->id, $player->role);
        $roleManager = app(RoleManager::class);
        $roleManager->afterDeath($game, $player);

        // Отправляем сообщение о смерти
        $deathMessage = $eliminationType->getDeathMessage($player->user->name, $player->role->getDisplayName());
        $this->messageService->sendSystemMessage($game, $deathMessage);
    }

    /**
     * Получает статистику живых ролей в игре
     */
    public function getRoleStatistics(Game $game): array
    {
        $alivePlayers = $game->alivePlayers()->get();

        // Группируем живых игроков по ролям
        $roleGroups = $alivePlayers->groupBy('role');

        $stats = [];
        foreach ($roleGroups as $roleKey => $players) {
            $count = $players->count();
            // Получаем первую роль из группы для отображения
            $role = $players->first()->role;
            $roleDisplayName = $role->getPluralDisplayName();
            $stats[] = "{$roleDisplayName}: {$count}";
        }

        return $stats;
    }

    /**
     * Обрабатывает множественные смерти (например, после ночных действий)
     */
    public function eliminateMultiplePlayers(Game $game, array $eliminations): void
    {
        $deathMessages = [];

        foreach ($eliminations as $elimination) {
            /** @var GamePlayer $player */
            $player = $elimination['player'];
            /** @var ActionType $eliminationType */
            $eliminationType = $elimination['type'];
        
            $this->eliminatePlayer($game, $player, $eliminationType);

            // Убиваем игрока
            $playerRole = $player->role->getDisplayName();
            $player->eliminate($eliminationType);
        }
        
        $this->sendRoleStatistics($game);
    }

    public function sendRoleStatistics(Game $game): void
    {
        $roleStats = $this->getRoleStatistics($game);

        if (!empty($roleStats)) {
            $statsMessage = 'Осталось в игре: ' . implode(', ', $roleStats);
            $this->messageService->sendSystemMessage($game, $statsMessage);
        }
    }
}
