<?php

namespace App\Console\Commands;

use App\Jobs\RunBotAIJob;
use Illuminate\Console\Command;

class RunBotAI extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'game:run-bot-ai';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Run AI logic for bots in active games';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Dispatching RunBotAIJob...');

        // Диспетчеризуем Job для выполнения
        RunBotAIJob::dispatch();

        $this->info('RunBotAIJob dispatched successfully');
    }
}
