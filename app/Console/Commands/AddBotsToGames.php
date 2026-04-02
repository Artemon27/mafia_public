<?php

namespace App\Console\Commands;

use App\Jobs\AddBotsToGamesJob;
use Illuminate\Console\Command;

class AddBotsToGames extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'game:add-bots';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Add bots to games that have bot settings enabled';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Dispatching AddBotsToGamesJob...');

        // Диспетчеризуем Job для выполнения
        AddBotsToGamesJob::dispatch();

        $this->info('AddBotsToGamesJob dispatched successfully');
    }
}
