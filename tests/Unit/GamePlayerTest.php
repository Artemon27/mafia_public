<?php

namespace Tests\Unit;

use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;
use App\Enums\ActionType;
use App\Enums\GameStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GamePlayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_player_can_vote_during_day()
    {
        $game = Game::factory()->create([
            'phase' => 'day',
            'status' => GameStatus::IN_PROGRESS
        ]);

        $user = User::factory()->create();
        $player = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'role' => 'citizen',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $this->assertTrue($player->canVoteDuringDay());
    }

    public function test_dead_player_cannot_vote_during_day()
    {
        $game = Game::factory()->create([
            'phase' => 'day',
            'status' => GameStatus::IN_PROGRESS
        ]);

        $user = User::factory()->create();
        $player = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'role' => 'citizen',
            'is_alive' => false,
            'joined_at' => now()
        ]);

        $this->assertFalse($player->canVoteDuringDay());
    }

    public function test_player_can_vote_during_evening()
    {
        $game = Game::factory()->create([
            'phase' => 'evening',
            'status' => GameStatus::IN_PROGRESS
        ]);

        $user = User::factory()->create();
        $player = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'role' => 'citizen',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $this->assertTrue($player->canVoteDuringEvening());
    }

    public function test_mafia_can_kill_at_night()
    {
        $game = Game::factory()->create([
            'phase' => 'night',
            'status' => GameStatus::IN_PROGRESS
        ]);

        $user = User::factory()->create();
        $player = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'role' => 'mafia',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $this->assertTrue($player->canKillAtNight());
    }

    public function test_maniac_can_kill_at_night()
    {
        $game = Game::factory()->create([
            'phase' => 'night',
            'status' => GameStatus::IN_PROGRESS
        ]);

        $user = User::factory()->create();
        $player = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'role' => 'maniac',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $this->assertTrue($player->canKillAtNight());
    }

    public function test_citizen_cannot_kill_at_night()
    {
        $game = Game::factory()->create([
            'phase' => 'night',
            'status' => GameStatus::IN_PROGRESS
        ]);

        $user = User::factory()->create();
        $player = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'role' => 'citizen',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $this->assertFalse($player->canKillAtNight());
    }

    public function test_player_elimination()
    {
        $game = Game::factory()->create([
            'current_players' => 2
        ]);

        $user = User::factory()->create();
        $player = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'role' => 'citizen',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $player->eliminate(ActionType::VOTE);

        $this->assertFalse($player->is_alive);
        $this->assertEquals(ActionType::VOTE, $player->elimination_reason);
        $this->assertNotNull($player->eliminated_at);

        // Проверяем, что счетчик игроков уменьшился
        $game->refresh();
        $this->assertEquals(1, $game->current_players);
    }

    public function test_role_display_names()
    {
        $game = Game::factory()->create();
        $users = User::factory()->count(3)->create();

        $citizen = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $users[0]->id,
            'role' => 'citizen',
            'joined_at' => now()
        ]);

        $mafia = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $users[1]->id,
            'role' => 'mafia',
            'joined_at' => now()
        ]);

        $maniac = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $users[2]->id,
            'role' => 'maniac',
            'joined_at' => now()
        ]);

        $this->assertEquals('Гражданин', $citizen->getRoleDisplayName());
        $this->assertEquals('Мафиози', $mafia->getRoleDisplayName());
        $this->assertEquals('Маньяк', $maniac->getRoleDisplayName());
    }

    public function test_bot_player_creation()
    {
        $game = Game::factory()->create();
        $user = User::factory()->create();

        $bot = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'role' => 'citizen',
            'is_bot' => true,
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $this->assertTrue($bot->is_bot);
        $this->assertTrue($bot->is_alive);
    }
}
