<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;
use App\Enums\GameStatus;
use App\Enums\GameType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_view_lobby()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/games');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page->component('Game/Lobby'));
    }

    public function test_authenticated_user_can_create_game()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/games', [
            'name' => 'Test Game',
            'game_type' => 'classic',
            'max_players' => 8,
            'with_bots' => true
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('games', [
            'name' => 'Test Game',
            'creator_id' => $user->id,
            'max_players' => 8
        ]);

        $this->assertDatabaseHas('game_players', [
            'user_id' => $user->id,
            'is_bot' => false
        ]);
    }

    public function test_guest_cannot_create_game()
    {
        $response = $this->post('/games', [
            'name' => 'Test Game',
            'max_players' => 8
        ]);

        $response->assertRedirect('/');
    }

    public function test_user_can_join_game()
    {
        $creator = User::factory()->create();
        $joiner = User::factory()->create();

        $game = Game::create([
            'name' => 'Test Game',
            'creator_id' => $creator->id,
            'game_type' => GameType::CLASSIC,
            'max_players' => 8,
            'current_players' => 1,
            'status' => 'waiting',
            'with_bots' => false
        ]);

        GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $creator->id,
            'joined_at' => now()
        ]);

        $response = $this->actingAs($joiner)->post("/games/{$game->id}/join");

        $response->assertRedirect("/games/{$game->id}");

        $this->assertDatabaseHas('game_players', [
            'game_id' => $game->id,
            'user_id' => $joiner->id
        ]);

        $game->refresh();
        $this->assertEquals(2, $game->current_players);
    }

    public function test_user_cannot_join_full_game()
    {
        $creator = User::factory()->create();
        $joiner = User::factory()->create();

        $game = Game::create([
            'name' => 'Test Game',
            'creator_id' => $creator->id,
            'game_type' => GameType::CLASSIC,
            'max_players' => 1,
            'current_players' => 1,
            'status' => 'waiting',
            'with_bots' => false
        ]);

        GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $creator->id,
            'joined_at' => now()
        ]);

        $response = $this->actingAs($joiner)->post("/games/{$game->id}/join");

        $response->assertRedirect();
        $response->assertSessionHasErrors();
    }

    public function test_creator_can_start_game()
    {
        $creator = User::factory()->create();
        $users = User::factory()->count(3)->create();

        $game = Game::create([
            'name' => 'Test Game',
            'creator_id' => $creator->id,
            'game_type' => GameType::CLASSIC,
            'max_players' => 8,
            'current_players' => 4,
            'status' => 'waiting',
            'with_bots' => false
        ]);

        // Добавляем игроков
        GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $creator->id,
            'joined_at' => now()
        ]);

        foreach ($users as $user) {
            GamePlayer::create([
                'game_id' => $game->id,
                'user_id' => $user->id,
                'joined_at' => now()
            ]);
        }

        $response = $this->actingAs($creator)->post("/games/{$game->id}/start");

        $response->assertRedirect();

        $game->refresh();
        $this->assertEquals(GameStatus::IN_PROGRESS, $game->status);
        $this->assertEquals('night', $game->phase->value);
        $this->assertNotNull($game->started_at);
    }

    public function test_non_creator_cannot_start_game()
    {
        $creator = User::factory()->create();
        $nonCreator = User::factory()->create();

        $game = Game::create([
            'name' => 'Test Game',
            'creator_id' => $creator->id,
            'game_type' => GameType::CLASSIC,
            'max_players' => 8,
            'current_players' => 4,
            'status' => 'waiting',
            'with_bots' => false
        ]);

        $response = $this->actingAs($nonCreator)->post("/games/{$game->id}/start");

        $response->assertRedirect();
        $response->assertSessionHasErrors();
    }

    public function test_player_can_send_message()
    {
        $user = User::factory()->create();

        $game = Game::create([
            'name' => 'Test Game',
            'creator_id' => $user->id,
            'game_type' => GameType::CLASSIC,
            'max_players' => 8,
            'current_players' => 1,
            'status' => GameStatus::IN_PROGRESS,
            'phase' => 'day',
            'with_bots' => false
        ]);

        GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $response = $this->actingAs($user)->post("/games/{$game->id}/message", [
            'message' => 'Hello everyone!'
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('game_messages', [
            'game_id' => $game->id,
            'user_id' => $user->id,
            'message' => 'Hello everyone!',
            'type' => 'chat'
        ]);
    }

    public function test_dead_player_cannot_send_message()
    {
        $user = User::factory()->create();

        $game = Game::create([
            'name' => 'Test Game',
            'creator_id' => $user->id,
            'game_type' => GameType::CLASSIC,
            'max_players' => 8,
            'current_players' => 1,
            'status' => GameStatus::IN_PROGRESS,
            'phase' => 'day',
            'with_bots' => false
        ]);

        GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'is_alive' => false,
            'joined_at' => now()
        ]);

        $response = $this->actingAs($user)->post("/games/{$game->id}/message", [
            'message' => 'Hello everyone!'
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors();
    }

    public function test_player_can_vote()
    {
        $user = User::factory()->create();
        $target = User::factory()->create();

        $game = Game::create([
            'name' => 'Test Game',
            'creator_id' => $user->id,
            'game_type' => GameType::CLASSIC,
            'max_players' => 8,
            'current_players' => 2,
            'status' => GameStatus::IN_PROGRESS,
            'phase' => 'day',
            'with_bots' => false
        ]);

        $player = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'role' => 'citizen',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $targetPlayer = GamePlayer::create([
            'game_id' => $game->id,
            'user_id' => $target->id,
            'role' => 'citizen',
            'is_alive' => true,
            'joined_at' => now()
        ]);

        $response = $this->actingAs($user)->post("/games/{$game->id}/vote", [
            'target_id' => $targetPlayer->id
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('game_actions', [
            'game_id' => $game->id,
            'player_id' => $player->id,
            'target_id' => $targetPlayer->id,
            'action_type' => 'vote',
            'phase' => 'day'
        ]);
    }

    public function test_validation_errors_on_invalid_game_creation()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/games', [
            'name' => '', // Invalid: empty name
            'max_players' => 2 // Invalid: less than 4
        ]);

        $response->assertSessionHasErrors(['name', 'max_players']);
    }

    public function test_game_with_bots_setting_is_stored()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/games', [
            'name' => 'Bot Game',
            'game_type' => 'classic',
            'max_players' => 8,
            'with_bots' => true
        ]);

        $this->assertDatabaseHas('games', [
            'name' => 'Bot Game',
            'creator_id' => $user->id,
            'with_bots' => true
        ]);
    }
}
