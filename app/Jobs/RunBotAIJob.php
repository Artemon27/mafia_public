<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameAction;
use App\Services\GameEventService;
use App\Services\GameMessageService;
use Illuminate\Support\Facades\Log;
use App\Enums\Role;
use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\MessageType;

class RunBotAIJob implements ShouldQueue
{
    use Queueable, Dispatchable, InteractsWithQueue, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The maximum number of seconds the job can run.
     */
    public int $timeout = 30;

    /**
     * Create a new job instance.
     */
    public function __construct(
        private readonly GameMessageService $messageService = new GameMessageService()
    ) {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            $games = Game::where('status', GameStatus::IN_PROGRESS)
                ->whereHas('players', function ($query) {
                    $query->where('is_bot', true)->where('is_alive', true);
                })
                ->with(['players.user'])
                ->get();

            foreach ($games as $game) {
                try {
                    $this->processBotActionsInGame($game);
                } catch (\Exception $e) {
                    Log::error("Error processing bot actions for game {$game->id}", [
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString()
                    ]);
                }
            }
        } catch (\Exception $e) {
            Log::error("Critical error in RunBotAIJob", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    private function processBotActionsInGame(Game $game): void
    {
        $bots = $game->players()
            ->where('is_bot', true)
            ->where('is_alive', true)
            ->get();

        foreach ($bots as $bot) {
            try {
                // Случайно отправляем сообщения (10% шанс)
                if (rand(1, 100) <= 10) {
                    $this->sendRandomMessage($game, $bot);
                }

                // Обрабатываем действия в зависимости от фазы
                match ($game->phase) {
                    GamePhase::DAY => $this->handleDayPhase($game, $bot),
                    GamePhase::EVENING => $this->handleEveningPhase($game, $bot),
                    GamePhase::NIGHT => $this->handleNightPhase($game, $bot),
                    GamePhase::STARTING => null,
                    GamePhase::ROLE_SELECTION => null,
                };
            } catch (\Exception $e) {
                Log::error("Error processing bot {$bot->id} actions", [
                    'error' => $e->getMessage(),
                    'bot_id' => $bot->id,
                    'game_id' => $game->id
                ]);
            }
        }
    }

    private function sendRandomMessage(Game $game, GamePlayer $bot): void
    {
        $messages = match ($game->phase) {
            GamePhase::DAY => [
                'Кого будем голосовать?',
                'Нужно найти мафию!',
                'Кто ведет себя подозрительно?',
                'Давайте обсудим кандидатов',
                'Мне кажется, мафия среди нас'
            ],
            GamePhase::EVENING => [
                'Сложное решение...',
                'Не уверен в этом выборе',
                'Надо подумать',
                'Что скажут другие?',
                'Время принимать решение'
            ],
            GamePhase::NIGHT => null,
            GamePhase::STARTING => null,
            GamePhase::ROLE_SELECTION => null,
        };

        if (!$messages) {
            return;
        }

        $message = $messages[array_rand($messages)];
        $gameEventService = app(GameEventService::class);

        $gameMessage = $gameEventService->createMessageEvent(
            game: $game,
            player: $bot,
            message: $message,
            type: MessageType::CHAT
        );
    }

    /**
     * Handle bot actions during day phase
     */
    private function handleDayPhase(Game $game, GamePlayer $bot): void
    {
        // Проверяем, голосовал ли уже бот
        $hasVoted = GameAction::where(column: 'game_id', operator: $game->id)
            ->where(column: 'player_id', operator: $bot->id)
            ->where(column: 'action_type', operator: ActionType::VOTE)
            ->where(column: 'phase', operator: GamePhase::DAY)
            ->where(column: 'round', operator: $game->day_number)
            ->exists();

        if (!$hasVoted && rand(1, 100) <= 60) { // 60% шанс проголосовать
            $this->makeRandomVote($game, $bot, GamePhase::DAY);
        }
    }

    /**
     * Handle bot actions during evening phase
     */
    private function handleEveningPhase(Game $game, GamePlayer $bot): void
    {
        // Проверяем, не выставлен ли сам бот на казнь
        if ($game->nominated_player_id === $bot->id) {
            return;
        }

        // Проверяем, голосовал ли уже бот за казнь/помилование
        $hasVoted = GameAction::where(column: 'game_id', operator: $game->id)
            ->where(column: 'player_id', operator: $bot->id)
            ->whereIn(column: 'action_type', values: [ActionType::EXECUTE, ActionType::PARDON])
            ->where(column: 'phase', operator: GamePhase::EVENING)
            ->where(column: 'round', operator: $game->day_number)
            ->exists();

        if (!$hasVoted && rand(1, 100) <= 70) { // 70% шанс проголосовать
            $this->makeRandomExecuteVote($game, $bot);
        }
    }

    /**
     * Handle bot actions during night phase
     */
    private function handleNightPhase(Game $game, GamePlayer $bot): void
    {
        if (!$bot->role->canPerformNightAction()) {
            return;
        }

        $actionType = match ($bot->role) {
            Role::MAFIA => ActionType::KILL,
            Role::MANIAC => ActionType::STAB,
            Role::DOCTOR => ActionType::HEAL,
            Role::KOMISSAR => ActionType::CHECK,
            default => null
        };

        if (!$actionType) {
            return;
        }

        // Проверяем, действовал ли уже бот этой ночью
        $hasActed = GameAction::where(column: 'game_id', operator: $game->id)
            ->where(column: 'player_id', operator: $bot->id)
            ->where(column: 'action_type', operator: $actionType)
            ->where(column: 'phase', operator: GamePhase::NIGHT)
            ->where(column: 'round', operator: $game->day_number)
            ->exists();

        if (!$hasActed && rand(1, 100) <= 80) { // 80% шанс действовать
            $this->makeRandomNightAction($game, $bot, $actionType);
        }
    }

    /**
     * Make random vote during day/evening phase
     */
    private function makeRandomVote(Game $game, GamePlayer $bot, GamePhase $phase): void
    {
        $targets = $game->players()
            ->where('is_alive', true)
            ->where('id', '!=', $bot->id)
            ->get();

        if ($targets->isEmpty()) {
            return;
        }

        $target = $targets->random();

        $gameEventService = app(GameEventService::class);
        $gameEventService->createPlayerActionEvent(
            game: $game,
            player: $bot,
            actionType: ActionType::VOTE,
            target: $target
        );
    }

    /**
     * Make random execute/pardon vote
     */
    private function makeRandomExecuteVote(Game $game, GamePlayer $bot): void
    {
        // Рандомно голосуем за казнь или помилование
        $executeVote = rand(1, 100) <= 50; // 50% за казнь, 50% за помилование
        $actionType = $executeVote ? ActionType::EXECUTE : ActionType::PARDON;

        $gameEventService = app(GameEventService::class);
        $gameEventService->createPlayerActionEvent(
            game: $game,
            player: $bot,
            actionType: $actionType,
            target: null
        );
    }

    /**
     * Make random night action (kill/stab/heal)
     */
    private function makeRandomNightAction(Game $game, GamePlayer $bot, ActionType $actionType): void
    {
        $targets = $game->players()
            ->where('is_alive', true)
            ->where('id', '!=', $bot->id)
            ->get();

        // Мафия не убивает других мафиози (если их несколько)
        if ($bot->role === Role::MAFIA) {
            $targets = $targets->where('role', '!=', Role::MAFIA);
        }

        if ($targets->isEmpty()) {
            return;
        }

        $target = $targets->random();

        $gameEventService = app(GameEventService::class);
        $gameEventService->createPlayerActionEvent(
            game: $game,
            player: $bot,
            actionType: $actionType,
            target: $target
        );
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('RunBotAIJob failed', [
            'error' => $exception->getMessage(),
            'trace' => $exception->getTraceAsString()
        ]);
    }
}
