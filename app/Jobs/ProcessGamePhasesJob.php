<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Game;
use App\Models\GameAction;
use App\Models\GamePlayer;
use App\Models\GameMessage;
use App\Events\GameUpdated;
use App\Events\PhaseChanged;
use App\Events\MessageSent;
use App\Services\GameMessageService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use App\Enums\Role;
use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Managers\ActionManager;
use App\Managers\RoleManager;
use App\Resolvers\NightEffectResolver;
use App\Services\GameBroadcastService;
use App\Services\GameService;
use App\Services\GameEventService;
use App\Events\GameCountdown;

class ProcessGamePhasesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 60;

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    public $tries = 3;

    /**
     * Create a new job instance.
     */
    public function __construct(
        private readonly GameMessageService $messageService,
        private readonly GameBroadcastService $broadcastService
    ) {
        //
    }
    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            // Загружаем только необходимые данные без actions, чтобы уменьшить размер
            $games = Game::where('status', GameStatus::WAITING)
                ->where('phase', GamePhase::STARTING)
                ->get();

            foreach ($games as $game) {
                DB::transaction(function () use ($game) {
                    // Перезагружаем игру с блокировкой строки
                    $lockedGame = Game::lockForUpdate()->find($game->id);
                    Log::info("Processing game {$game->id}, revision: {$lockedGame->revision}");
                    try {
                        $lockedGame->increment('revision');
                        $lockedGame->update([
                            'status' => GameStatus::IN_PROGRESS
                        ]);
                        $this->broadcastService->broadcastStatusChanged($lockedGame);
                        Log::info("Broadcasted status changed for game {$game->id}, revision: {$lockedGame->revision}");
                    } catch (\Exception $e) {
                        Log::error("Error processing game {$game->id}", [
                            'error' => $e->getMessage(),
                            'trace' => $e->getTraceAsString()
                        ]);
                    }
                });                
            }

            $games = Game::where('status', GameStatus::IN_PROGRESS)
                ->select('id')
                ->get();

            foreach ($games as $game) {
                try {
                    $this->processGamePhase($game->id);
                } catch (\Exception $e) {
                    Log::error("Error processing game {$game->id}", [
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString()
                    ]);
                }
            }
        } catch (\Exception $e) {
            Log::error("Critical error in ProcessGamePhasesJob", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    private function processGamePhase(int $gameId): void
    {
        GameBroadcastService::startTracking();
        // Используем транзакцию с блокировкой для предотвращения race condition
        DB::transaction(function () use ($gameId) {
            // Перезагружаем игру с блокировкой строки
            $lockedGame = Game::lockForUpdate()->find($gameId);
            if (!$lockedGame || $lockedGame->status !== GameStatus::IN_PROGRESS) {
                return; // Игра была изменена или завершена другим процессом
            }

            if (!$lockedGame->phase_started_at) {
                return;
            }

            // Если время фазы в будущем, корректируем его
            if ($lockedGame->phase_started_at->isFuture()) {
                $lockedGame->update(['phase_started_at' => now()]);
                return; // Даем время на следующий цикл
            }

            $lockedGame->increment('revision');
            $this->processGameEvents($lockedGame);
            $this->processGamePhaseLogic($lockedGame);

            if (!GameBroadcastService::hasBroadcasts()) {
                $lockedGame->decrement('revision');
            }
        });

        // Отправляем GameUpdated ПОСЛЕ завершения транзакции, если нужно
        // if ($this->shouldBroadcastGameUpdate) {
        //     $game->refresh();
        //     $broadcastService = app(abstract: GameBroadcastService::class);
        //     $broadcastService->broadcastGameUpdate($game);
        // }
    }

    /**
     * Process pending game events
     */
    private function processGameEvents(Game $game): void
    {
        $eventService = app(GameEventService::class);
        $pendingEvents = $eventService->getPendingEvents($game);

        if ($pendingEvents->isEmpty()) {
            return;
        }

        foreach ($pendingEvents as $event) {
            try {
                $eventService->processEvent($game, $event);
                $eventService->applyEvent($event);
            } catch (\Exception $e) {
                GameBroadcastService::markBroadcast();
                $this->messageService->sendSystemMessage($game, $e->getMessage(), true);
                $eventService->cancelEvent($event, $e->getMessage());
            }
        }
    }

    private function processGamePhaseLogic(Game $game): void
    {
        $phase = $game->phase;

        if ($phase === GamePhase::STARTING) {
            $this->processStartingPhase($game);
            return;
        }

        $phaseSeconds = abs($game->phase_started_at->diffInSeconds(now()));

        // Минимальное время фазы
        $minPhaseTime = match ($phase) {
            GamePhase::ROLE_SELECTION => 5,
            GamePhase::NIGHT => 5,
            default => 5
        };

        if ($phaseSeconds < $minPhaseTime) {
            return;
        }

        $shouldAutoTransition = $phaseSeconds >= $phase->getTimeLimit();

        // Проверяем, можно ли перейти раньше
        $canTransitionEarly = $this->canTransitionEarly($game);

        if ($shouldAutoTransition || $canTransitionEarly) {
            $this->transitionToNextPhase($game);
        }
    }

    /**
     * Process STARTING phase with countdown
     */
    private function processStartingPhase(Game $game): void
    {
        $phaseSeconds = abs($game->phase_started_at->diffInSeconds(now()));
        $countdownDuration = 10; // 10 секунд countdown

        $secondsRemaining = $countdownDuration - $phaseSeconds;

        // Broadcast countdown каждую секунду
        if ($secondsRemaining > 0 && $secondsRemaining <= $countdownDuration) {
            $this->broadcastService->broadcastGameCountdown($game, (int)$secondsRemaining);
        }

        // После завершения countdown переходим к следующей фазе
        if ($phaseSeconds >= $countdownDuration) {
            $this->completeGameStart($game);
        }
    }

    /**
     * Complete game start and transition to first game phase
     */
    private function completeGameStart(Game $game): void
    {
        $gameService = app(GameService::class);

        // Определяем следующую фазу
        $nextPhase = $game->choose_role ? GamePhase::ROLE_SELECTION : GamePhase::NIGHT;

        // Назначаем роли только если это не фаза выбора ролей
        if ($nextPhase === GamePhase::ROLE_SELECTION) {
            $gameService->prepareRoleCards($game);
        } else {
            $gameService->assignRoles($game);
        }

        $this->broadcastService->broadcastPhaseChanged($game, $game->phase->value, $nextPhase->value);

        // Переходим к следующей фазе
        $game->update([
            'phase' => $nextPhase,
            'day_number' => 1,
            'phase_started_at' => now(),
        ]);

        // Отправляем соответствующие сообщения
        if ($nextPhase === GamePhase::ROLE_SELECTION) {
            $gameService->sendRoleSelectionMessages($game);
        } else {
            $gameService->sendGameStartMessages($game);
        }
    }

    private function canTransitionEarly(Game $game): bool
    {
        $gamePhase = $game->phase;

        return match ($gamePhase) {
            GamePhase::STARTING => false,
            GamePhase::ROLE_SELECTION => $this->allRoleSelectionsComplete($game),
            GamePhase::NIGHT => $this->allNightActionsComplete($game),
            GamePhase::DAY => $this->allDayVotesComplete($game),
            GamePhase::EVENING => $this->allEveningVotesComplete($game),
        };
    }

    /**
     * Check if all role selections are complete
     */
    private function allRoleSelectionsComplete(Game $game): bool
    {
        $settings = $game->settings ?? [];
        $countBots = $game->players()->where('is_bot', true)->count();
        $selectedRoles = (array)($settings['selected_roles'] ?? []);

        // Все игроки выбрали роли
        return (count($selectedRoles) + $countBots) >= $game->total_players;
    }

    /**
     * Check if all night actions are complete
     */
    private function allNightActionsComplete(Game $game): bool
    {
        $alivePlayers = $game->alivePlayers()->get();
        // Получаем игроков с активными ночными ролями
        $activeRolePlayers = $alivePlayers->filter(function ($player) {
            return $player->role->canPerformNightAction();
        });

        if ($activeRolePlayers->isEmpty()) {
            return true; // Нет активных ролей
        }

        // Проверяем, прошло ли минимум 5 секунд с начала ночи
        // Это дает время игрокам увидеть что началась ночь
        if ($game->phase_started_at && abs(now()->diffInSeconds($game->phase_started_at)) < 5) {
            return false;
        }

        // Получаем всех игроков, которые уже действовали этой ночью
        $nightActions = $game->actions()
            ->where('phase', GamePhase::NIGHT)
            ->where('round', $game->day_number)
            ->whereIn('action_type', ActionType::getNightActions())
            ->pluck('player_id')
            ->unique();

        // Все активные роли сделали ход
        return $activeRolePlayers->pluck('id')->diff($nightActions)->isEmpty();
    }

    /**
     * Check if all day votes are complete
     */
    private function allDayVotesComplete(Game $game): bool
    {
        $alivePlayers = $game->alivePlayers()->get();

        if ($alivePlayers->isEmpty()) {
            return true;
        }

        $dayVotes = $game->actions()
            ->where('phase', GamePhase::DAY)
            ->where('round', $game->day_number)
            ->where('action_type', ActionType::VOTE)
            ->pluck('player_id')
            ->unique();

        // Все живые игроки проголосовали
        return $alivePlayers->pluck('id')->diff($dayVotes)->isEmpty();
    }

    /**
     * Check if all evening votes are complete
     */
    private function allEveningVotesComplete(Game $game): bool
    {
        $alivePlayers = $game->alivePlayers()->get();
        $nominatedPlayer = $game->nominated_player_id ? GamePlayer::find($game->nominated_player_id) : null;

        // Если нет номинированного игрока, можно переходить к следующей фазе
        if (!$nominatedPlayer || $alivePlayers->isEmpty()) {
            return true;
        }

        // Исключаем номинированного игрока из голосования
        $votingPlayers = $alivePlayers->where('id', '!=', $nominatedPlayer->id);

        if ($votingPlayers->isEmpty()) {
            return true;
        }

        $eveningVotes = $game->actions()
            ->where('phase', GamePhase::EVENING)
            ->where('round', $game->day_number)
            ->whereIn('action_type', [ActionType::EXECUTE, ActionType::PARDON])
            ->pluck('player_id')
            ->unique();

        // Все голосующие игроки проголосовали
        return $votingPlayers->pluck('id')->diff($eveningVotes)->isEmpty();
    }

    /**
     * Transition to next phase
     */
    private function transitionToNextPhase(Game $game): void
    {
        $currentPhase = $game->phase;
        $nextPhase = $currentPhase->getNext();

        // НОВОЕ: Отменяем события старой фазы
        $eventService = app(GameEventService::class);
        $eventService->cancelOldPhaseEvents($game, $currentPhase);

        // Выполняем действия перед сменой фазы
        match ($currentPhase) {
            GamePhase::ROLE_SELECTION => $this->processRoleSelection($game),
            GamePhase::NIGHT => $this->processNightActions($game),
            GamePhase::DAY => $this->processDayVotes($game),
            GamePhase::EVENING => $this->processEveningVotes($game),
        };

        // Проверяем условия победы
        $winner = $game->checkWinConditions();

        if ($winner !== Role::UNASSIGNED) {
            $game->update([
                'status' => 'finished',
                'phase' => null,
                'finished_at' => now(),
                'winner' => $winner
            ]);

            GameBroadcastService::markBroadcast();
            $this->messageService->sendSystemMessage($game, "Игра окончена! " . $winner->getWinMessage());
            // $this->broadcastService->broadcastGameUpdate($game);
            return;
        }

        // Переходим к следующей фазе
        $updateData = [
            'phase' => $nextPhase,
            'phase_started_at' => now()
        ];

        // Увеличиваем номер дня при переходе от ночи к дню
        if ($currentPhase === GamePhase::EVENING && $nextPhase === GamePhase::NIGHT) {
            $updateData['day_number'] = $game->day_number + 1;
        }

        $game->update($updateData);
        $this->broadcastService->broadcastPhaseChanged($game, $currentPhase->value, $nextPhase->value);

        Log::info("Game {$game->id}: {$currentPhase->value} → {$nextPhase->value}");
    }

    /**
     * Process role selection completion
     */
    private function processRoleSelection(Game $game): void
    {
        $gameService = app(GameService::class);
        $gameService->completeRoleSelection($game, false);
    }

    /**
     * Process night actions
     */
    private function processNightActions(Game $game): void
    {
        $alivePlayers = $game->alivePlayers()->get();

        // Получаем всех игроков с активными ночными ролями
        $aliveActiveRolePlayers = $alivePlayers->filter(function ($player) {
            return $player->role->canPerformNightAction();
        });

        // Инициализируем массив эффектов для каждого игрока
        $playerEffects = [];
        foreach ($alivePlayers as $player) {
            $playerEffects[$player->id] = [
                'player' => $player,
                'kill_attempts' => 0,
                'stab_attempts' => 0,
                'heal_attempts' => 0,
                'check_attempts' => 0,
                'killers' => [],
                'healers' => [],
                'checkers' => []
            ];
        }

        $roleManager = app(RoleManager::class);

        // Получаем уникальные активные роли
        $activeRoles = $aliveActiveRolePlayers->pluck('role')->unique();

        // Для каждой уникальной роли обрабатываем её ночные действия
        foreach ($activeRoles as $role) {
            $roleHandler = $roleManager->getRoleHandler($role);
            $roleHandler->processNightEffects($game, $playerEffects);
        }

        // Теперь обрабатываем все накопленные эффекты и определяем результат
        $nightEffectResolver = app(NightEffectResolver::class);
        $nightResults = $nightEffectResolver->resolveEffects($playerEffects);

        // Отправляем утренние сообщения (но не о смертях - их обработает GameService)
        foreach ($nightResults['messages'] as $message) {
            $this->messageService->sendSystemMessage($game, $message);
            GameBroadcastService::markBroadcast();
        }

        // Обрабатываем смерти через GameService
        if (!empty($nightResults['deaths'])) {
            app(GameService::class)->eliminateMultiplePlayers($game, $nightResults['deaths']);
        }
    }

    /**
     * Determine death method based on attack types
     */
    private function getDeathMethod(int $killAttempts, int $stabAttempts): string
    {
        if ($killAttempts > 0 && $stabAttempts > 0) {
            // И застрелен, и зарезан
            return "зарезан и застрелен";
        } elseif ($killAttempts > 0) {
            // Только застрелен
            return "застрелен";
        } elseif ($stabAttempts > 0) {
            // Только зарезан
            return "зарезан";
        } else {
            // На всякий случай
            return "убит";
        }
    }

    /**
     * Process day votes
     */
    private function processDayVotes(Game $game): void
    {
        $dayVotes = $game->actions()
            ->where(column: 'phase', operator: GamePhase::DAY)
            ->where(column: 'round', operator: $game->day_number)
            ->where(column: 'action_type', operator: ActionType::VOTE)
            ->with(relations: ['target', 'player'])
            ->get();

        if ($dayVotes->isEmpty()) {
            $this->messageService->sendSystemMessage($game, "Никто не был номинирован на казнь.");
            GameBroadcastService::markBroadcast();
            return;
        }

        // Подсчитываем голоса
        $voteCount = $dayVotes->groupBy('target_id')->map(function ($votes) {
            return $votes->count();
        });

        // Находим игрока с наибольшим количеством голосов
        $maxVotes = $voteCount->max();
        $nominatedIds = $voteCount->filter(function ($votes) use ($maxVotes) {
            return $votes === $maxVotes;
        })->keys();

        if ($nominatedIds->count() > 1) {
            // Ничья - никого не номинируют
            $this->messageService->sendSystemMessage($game, "Голоса разделились поровну. Никто не номинирован на казнь.");
            GameBroadcastService::markBroadcast();
            $game->update(['nominated_player_id' => null]);
        } else {
            // Номинируем игрока
            $nominatedId = $nominatedIds->first();
            $nominatedPlayer = GamePlayer::find($nominatedId);
            $game->update(['nominated_player_id' => $nominatedId]);

            $playerRole = $nominatedPlayer->getRoleDisplayName();
            $nominationMessage = $this->messageService->sendSystemMessage($game, "{$nominatedPlayer->user->name} номинирован на казнь. Голосуйте за казнь или помилование!");
            $this->broadcastService->broadcastNominatedPlayer($game, $nominatedId);
        }
    }

    /**
     * Process evening votes
     */
    private function processEveningVotes(Game $game): void
    {
        $nominatedPlayer = $game->nominated_player_id ? GamePlayer::find($game->nominated_player_id) : null;

        if (empty($nominatedPlayer)) {
            // $this->messageService->sendSystemMessage($game, "Нет номинированного игрока для голосования.");
            // GameBroadcastService::markBroadcast();
            return;
        }

        // Проверяем что игрок еще жив (защита от дублирования)
        if (!$nominatedPlayer->is_alive) {
            Log::warning("Attempted to process evening votes for already dead player", [
                'game_id' => $game->id,
                'player_id' => $nominatedPlayer->id,
                'player_name' => $nominatedPlayer->user->name
            ]);
            return;
        }

        $eveningVotes = $game->actions()
            ->where(column: 'phase', operator: GamePhase::EVENING)
            ->where(column: 'round', operator: $game->day_number)
            ->whereIn(column: 'action_type', values: [ActionType::EXECUTE, ActionType::PARDON])
            ->with(relations: ['target', 'player'])
            ->get();

        $executeVotes = $eveningVotes->where('action_type', ActionType::EXECUTE)->count();
        $pardonVotes = $eveningVotes->where('action_type', ActionType::PARDON)->count();

        if ($executeVotes > $pardonVotes) {
            $gameService = app(GameService::class);
            $gameService->eliminatePlayer($game, $nominatedPlayer, ActionType::EXECUTE);
            $gameService->sendRoleStatistics($game);
        } else {
            $this->messageService->sendSystemMessage($game, "{$nominatedPlayer->user->name} был помилован и остается в игре.");
            GameBroadcastService::markBroadcast();
        }

        // Сбрасываем номинацию
        $game->update(['nominated_player_id' => null]);
    }

    private function getWinnerDisplayName(string $winner): string
    {
        return match ($winner) {
            'mafia' => 'Мафия',
            'town' => 'Мирные жители',
            'maniac' => 'Маньяк',
            default => 'Неизвестно'
        };
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('ProcessGamePhasesJob failed', [
            'error' => $exception->getMessage(),
            'trace' => $exception->getTraceAsString()
        ]);
    }
}
