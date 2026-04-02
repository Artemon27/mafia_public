<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Jobs\AddBotsToGamesJob;
use App\Jobs\RunBotAIJob;
use App\Jobs\ProcessGamePhasesJob;
use App\Services\GameMessageService;
use App\Services\GameBroadcastService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Игровые команды через Queue Jobs для высокочастотного выполнения
// Scheduler диспетчеризует Jobs, а queue workers обрабатывают их параллельно

// Добавление ботов в игры каждые 30 секунд
Schedule::job(new AddBotsToGamesJob())
    ->everyThirtySeconds()
    ->withoutOverlapping();

// Запуск ИИ ботов каждые 10 секунд
Schedule::job(new RunBotAIJob())
    ->everyTenSeconds()
    ->withoutOverlapping();

// Обработка фаз игры каждые 5 секунд
Schedule::job(new ProcessGamePhasesJob(app(GameMessageService::class), app(GameBroadcastService::class)))
    ->everySecond()
    ->withoutOverlapping();

// Очистка блокировок планировщика каждые 10 минут
Schedule::command('schedule:clear-cache')
    ->hourly();

if (app()->environment('development')) {
    Schedule::command('telescope:prune --hours=4')->everyFourHours();
}