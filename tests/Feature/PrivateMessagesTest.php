<?php

use App\Models\Game;
use App\Models\GameMessage;
use App\Models\GamePlayer;
use App\Models\User;
use App\Services\GameMessageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Enums\GamePhase;
use App\Enums\GameStatus;

class PrivateMessagesTest extends TestCase
{
    use RefreshDatabase;

    private Game $game;
    private User $user1;
    private User $user2;
    private User $user3;
    private GamePlayer $player1;
    private GamePlayer $player2;
    private GamePlayer $player3;

    protected function setUp(): void
    {
        parent::setUp();

        // Создаем пользователей
        $this->user1 = User::factory()->create(['name' => 'Player1']);
        $this->user2 = User::factory()->create(['name' => 'Player2']);
        $this->user3 = User::factory()->create(['name' => 'Player3']);

        // Создаем игру
        $this->game = Game::factory()->create([
            'creator_id' => $this->user1->id,
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::DAY,
        ]);

        // Добавляем игроков
        $this->player1 = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->user1->id,
            'is_alive' => true,
        ]);

        $this->player2 = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->user2->id,
            'is_alive' => true,
        ]);

        $this->player3 = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'user_id' => $this->user3->id,
            'is_alive' => true,
        ]);
    }

    public function test_can_send_private_message()
    {
        $this->actingAs($this->user1)
            ->post("/games/{$this->game->id}/message", [
                'message' => 'Приватное сообщение',
                'is_private' => true,
                'reply_to' => $this->user2->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('game_messages', [
            'game_id' => $this->game->id,
            'user_id' => $this->user1->id,
            'message' => 'Приватное сообщение',
            'is_private' => true,
            'reply_to' => $this->user2->id,
        ]);
    }

    public function test_cannot_send_private_message_to_non_player()
    {
        $nonPlayer = User::factory()->create();

        $this->actingAs($this->user1)
            ->post("/games/{$this->game->id}/message", [
                'message' => 'Приватное сообщение',
                'is_private' => true,
                'reply_to' => $nonPlayer->id,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors();
    }

    public function test_private_message_visibility_in_api()
    {
        // Создаем приватное сообщение от user1 к user2
        $privateMessage = GameMessage::create([
            'game_id' => $this->game->id,
            'user_id' => $this->user1->id,
            'message' => 'Приватное сообщение',
            'type' => 'chat',
            'phase' => GamePhase::DAY,
            'is_private' => true,
            'reply_to' => $this->user2->id,
        ]);

        // Создаем обычное сообщение
        $publicMessage = GameMessage::create([
            'game_id' => $this->game->id,
            'user_id' => $this->user1->id,
            'message' => 'Обычное сообщение',
            'type' => 'chat',
            'phase' => GamePhase::DAY,
            'is_private' => false,
        ]);

        // User1 (отправитель) должен видеть оба сообщения
        $response1 = $this->actingAs($this->user1)
            ->get("/games/{$this->game->id}/updates")
            ->assertOk();

        $messages1 = $response1->json('game.messages');
        $this->assertCount(2, $messages1);

        // User2 (получатель) должен видеть оба сообщения
        $response2 = $this->actingAs($this->user2)
            ->get("/games/{$this->game->id}/updates")
            ->assertOk();

        $messages2 = $response2->json('game.messages');
        $this->assertCount(2, $messages2);

        // User3 (посторонний) должен видеть только обычное сообщение
        $response3 = $this->actingAs($this->user3)
            ->get("/games/{$this->game->id}/updates")
            ->assertOk();

        $messages3 = $response3->json('game.messages');
        $this->assertCount(1, $messages3);
        $this->assertEquals('Обычное сообщение', $messages3[0]['message']);
    }

    public function test_private_messages_allowed_during_night_phase()
    {
        // Переводим игру в ночную фазу
        $this->game->update(['phase' => GamePhase::NIGHT]);

        // Обычные сообщения запрещены ночью
        $this->actingAs($this->user1)
            ->post("/games/{$this->game->id}/message", [
                'message' => 'Обычное сообщение',
                'is_private' => false,
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('game_messages', [
            'message' => 'Обычное сообщение',
        ]);

        // Приватные сообщения разрешены ночью
        $this->actingAs($this->user1)
            ->post("/games/{$this->game->id}/message", [
                'message' => 'Приватное сообщение ночью',
                'is_private' => true,
                'reply_to' => $this->user2->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('game_messages', [
            'message' => 'Приватное сообщение ночью',
            'is_private' => true,
        ]);
    }

    public function test_validation_rules_for_private_messages()
    {
        // Тест валидации: is_private должно быть boolean
        $this->actingAs($this->user1)
            ->post("/games/{$this->game->id}/message", [
                'message' => 'Тест',
                'is_private' => 'not_boolean',
                'reply_to' => $this->user2->id,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['is_private']);

        // Тест валидации: reply_to должен существовать в таблице users
        $this->actingAs($this->user1)
            ->post("/games/{$this->game->id}/message", [
                'message' => 'Тест',
                'is_private' => true,
                'reply_to' => 99999, // Несуществующий пользователь
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['reply_to']);
    }

    public function test_game_resource_includes_chat_players()
    {
        $response = $this->actingAs($this->user1)
            ->get("/games/{$this->game->id}/updates")
            ->assertOk();

        $chatPlayers = $response->json('game.chat_players');
        
        $this->assertIsArray($chatPlayers);
        $this->assertCount(3, $chatPlayers);
        
        // Проверяем, что каждый игрок имеет правильную структуру
        foreach ($chatPlayers as $player) {
            $this->assertArrayHasKey('id', $player);
            $this->assertArrayHasKey('name', $player);
        }
        
        // Проверяем, что все наши пользователи присутствуют
        $playerIds = array_column($chatPlayers, 'id');
        $this->assertContains($this->user1->id, $playerIds);
        $this->assertContains($this->user2->id, $playerIds);
        $this->assertContains($this->user3->id, $playerIds);
    }

    public function test_dead_players_not_included_in_chat_players()
    {
        // Убиваем одного игрока
        $this->player3->update(['is_alive' => false]);

        $response = $this->actingAs($this->user1)
            ->get("/games/{$this->game->id}/updates")
            ->assertOk();

        $chatPlayers = $response->json('game.chat_players');
        
        // Должно быть только 2 живых игрока
        $this->assertCount(2, $chatPlayers);
        
        $playerIds = array_column($chatPlayers, 'id');
        $this->assertContains($this->user1->id, $playerIds);
        $this->assertContains($this->user2->id, $playerIds);
        $this->assertNotContains($this->user3->id, $playerIds);
    }
}
