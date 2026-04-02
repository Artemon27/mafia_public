<?php

namespace App\Jobs;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Services\GameService;
use App\Traits\LogsJobExecution;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class AddBotsToGamesJob implements ShouldQueue
{
    use Queueable, LogsJobExecution;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The maximum number of seconds the job can run.
     */
    public int $timeout = 60;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        // Устанавливаем очередь для игровых задач
        $this->onQueue('game');
    }

        /**
     * Execute the job.
     */
    public function handle(): void
    {
        $startTime = $this->logJobStart('AddBotsToGamesJob');

        try {
            $gameService = app(GameService::class);

            // Найдем игры в лобби с включенными ботами
            $games = Game::where('status', GameStatus::WAITING)
                ->where('with_bots', true)
                ->whereColumn('current_players', '<', 'max_players')
                ->get();

            foreach ($games as $game) {
                try {
                    // Используем сервис с автозапуском
                    $gameService->addBotToGame($game, autoStart: true);
                } catch (\Exception $e) {
                    Log::error("Failed to add bot to game {$game->id}: " . $e->getMessage());
                    // Продолжаем обработку других игр
                }
            }

            $this->logJobSuccess('AddBotsToGamesJob', $startTime, ". Processed {$games->count()} games");
        } catch (\Exception $e) {
            $this->logJobError('AddBotsToGamesJob', $startTime, $e);
            throw $e;
        }
    }



    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('💥 AddBotsToGamesJob failed permanently: ' . $exception->getMessage());
    }
}
