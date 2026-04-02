<?php

namespace App\Console\Commands;

use App\Jobs\ProcessGamePhasesJob;
use Illuminate\Console\Command;

class ProcessGamePhases extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'game:process-phases';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Process game phase transitions and execute actions';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Dispatching ProcessGamePhasesJob...');

        // Диспетчеризуем Job для выполнения
        ProcessGamePhasesJob::dispatch();

        $this->info('ProcessGamePhasesJob dispatched successfully');
    }
}
