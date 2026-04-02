<?php

namespace Tests\Feature;

use App\Enums\ActionType;
use App\Enums\GameStatus;
use App\Enums\GamePhase;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;
use App\Services\GameService;
use App\Jobs\ProcessGamePhasesJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameIssuesTest extends TestCase
{
    use RefreshDatabase;

    public function test_game_starts_with_starting_phase_then_night()
    {
        $users = User::factory()->count(4)->create();
        $gameService = app(GameService::class);

        $game = $gameService->createGame([
            'name' => 'Test Game',
            'max_players' => 8,
            'game_type' => 'classic',
            'with_bots' => false,
            'choose_role' => false,
        ], $users[0]);

        // Добавляем игроков
        for ($i = 1; $i < 4; $i++) {
            $gameService->joinGame($game, $users[$i]);
        }

        // Начинаем игру
        $gameService->startGame($game);

        $game->refresh();

        // Игра должна начаться с фазы STARTING
        $this->assertEquals(GamePhase::STARTING, $game->phase);
        $this->assertEquals(GameStatus::IN_PROGRESS, $game->status);
        $this->assertEquals(0, $game->day_number);

        // Симулируем прохождение времени (10+ секунд для countdown)
        $game->update(['phase_started_at' => now()->subSeconds(11)]);

        // Обрабатываем через Job
        $job = app(ProcessGamePhasesJob::class);
        $job->handle();

        $game->refresh();

        // После countdown игра должна перейти в ночную фазу
        $this->assertEquals(GamePhase::NIGHT, $game->phase);
        $this->assertEquals(1, $game->day_number);
    }

    public function test_day_voting_works()
    {
        $users = User::factory()->count(4)->create();
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => 'day',
            'day_number' => 1,
            'phase_started_at' => now()->subSeconds(10),
            'with_bots' => false
        ]);

        // Создаем игроков с ролями
        $players = [];
        foreach ($users as $index => $user) {
            $players[] = GamePlayer::factory()->create([
                'game_id' => $game->id,
                'user_id' => $user->id,
                'role' => $index === 0 ? 'mafia' : 'citizen',
                'is_alive' => true
            ]);
        }

        $gameService = app(GameService::class);

        // Первый игрок голосует за второго - теперь создается событие
        $event = $gameService->performAction(
            $game,
            $users[0],
            ActionType::VOTE,
            $players[1]->id
        );

        // Verify event was created
        $this->assertInstanceOf(\App\Models\GameEvent::class, $event);
        $this->assertEquals('vote', $event->action_type->value);
        $this->assertEquals('day', $event->phase->value);
        $this->assertEquals($players[1]->id, $event->target_id);

        // Process the event through the job
        $job = app(ProcessGamePhasesJob::class);
        $job->handle();

        // Verify the action was created
        $action = \App\Models\GameAction::where('game_id', $game->id)
            ->where('player_id', $players[0]->id)
            ->where('action_type', ActionType::VOTE)
            ->first();

        $this->assertNotNull($action);
        $this->assertEquals('vote', $action->action_type->value);
        $this->assertEquals('day', $action->phase->value);
        $this->assertEquals($players[1]->id, $action->target_id);
    }

    public function test_join_game_works_correctly()
    {
        $creator = User::factory()->create();
        $joiner = User::factory()->create();
        $gameService = app(GameService::class);

        $game = $gameService->createGame([
            'name' => 'Join Test Game',
            'max_players' => 8,
            'with_bots' => false
        ], $creator);

        // Присоединяемся к игре
        $player = $gameService->joinGame($game, $joiner);

        $this->assertEquals($game->id, $player->game_id);
        $this->assertEquals($joiner->id, $player->user_id);

        $game->refresh();
        $this->assertEquals(2, $game->current_players);
    }

    public function test_dead_players_show_roles()
    {
        $users = User::factory()->count(4)->create();
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => 'night',
            'with_bots' => false
        ]);

        // Создаем игроков с разными ролями
        $mafiaPlayer = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $users[0]->id,
            'role' => 'mafia',
            'is_alive' => true
        ]);

        $citizenPlayer = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $users[1]->id,
            'role' => 'citizen',
            'is_alive' => true
        ]);

        // Убиваем гражданина
        $citizenPlayer->eliminate(ActionType::KILLED);

        $this->assertFalse($citizenPlayer->is_alive);
        $this->assertEquals(ActionType::KILLED, $citizenPlayer->elimination_reason);
        $this->assertEquals('Гражданин', $citizenPlayer->getRoleDisplayName());

        // Убиваем мафиози
        $mafiaPlayer->eliminate(ActionType::EXECUTE);

        $this->assertFalse($mafiaPlayer->is_alive);
        $this->assertEquals(ActionType::EXECUTE, $mafiaPlayer->elimination_reason);
        $this->assertEquals('Мафиози', $mafiaPlayer->getRoleDisplayName());
    }
}
