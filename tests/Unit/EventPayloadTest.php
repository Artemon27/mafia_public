<?php

namespace Tests\Unit;

use App\Events\GameUpdated;
use App\Events\MessageSent;
use App\Events\PhaseChanged;
use App\Models\Game;
use App\Models\GameMessage;
use App\Models\GamePlayer;
use App\Models\User;
use App\Enums\GameStatus;
use App\Enums\GamePhase;
use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventPayloadTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test that GameUpdated event payload with resources is within Pusher limits
     */
    public function test_game_updated_event_payload_with_resources_is_optimized()
    {
        // Create a game with maximum data to test worst-case scenario
        $creator = User::factory()->create();
        $game = Game::factory()->create([
            'creator_id' => $creator->id,
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::DAY,
            'current_players' => 8,
            'max_players' => 8,
        ]);

        // Add 8 players with users to simulate full game
        for ($i = 0; $i < 8; $i++) {
            $user = User::factory()->create();
            GamePlayer::factory()->create([
                'game_id' => $game->id,
                'user_id' => $user->id,
                'role' => collect([Role::CITIZEN, Role::MAFIA, Role::MANIAC, Role::DOCTOR])->random(),
                'is_alive' => true,
            ]);
        }

        $game->load(['players.user', 'creator']);
        $testUser = $game->players->first()->user; // Берем первого игрока для теста
        $event = new GameUpdated($game, $testUser);
        $payload = $event->broadcastWith();

        $payloadSize = strlen(json_encode($payload));

        // Pusher has a 10KB limit, resources should keep us well under that
        $this->assertLessThan(8192, $payloadSize, "GameUpdated payload size ($payloadSize bytes) exceeds safe limit");

        // Verify resource structure
        $this->assertArrayHasKey('game', $payload);
        $this->assertArrayHasKey('players', $payload['game']);
        $this->assertArrayHasKey('creator', $payload['game']);
        $this->assertCount(8, $payload['game']['players']);

        echo "GameUpdated payload size: {$payloadSize} bytes\n";
    }

    /**
     * Test that PhaseChanged event payload with resources is minimal
     */
    public function test_phase_changed_event_payload_with_resources_is_minimal()
    {
        $creator = User::factory()->create();
        $game = Game::factory()->create([
            'creator_id' => $creator->id,
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
        ]);

        $event = new PhaseChanged($game, 'day', 'night', $creator);
        $payload = $event->broadcastWith();

        $payloadSize = strlen(json_encode($payload));

        // PhaseChanged with GamePhaseResource should be very lightweight
        $this->assertLessThan(512, $payloadSize, "PhaseChanged payload size ($payloadSize bytes) exceeds safe limit");

        // Verify resource structure
        $this->assertArrayHasKey('game', $payload);
        $this->assertArrayHasKey('id', $payload['game']);
        $this->assertArrayHasKey('phase', $payload['game']);
        $this->assertEquals('night', $payload['newPhase']);

        echo "PhaseChanged payload size: {$payloadSize} bytes\n";
    }

    /**
     * Test that MessageSent event payload with resources is optimized
     */
    public function test_message_sent_event_payload_with_resources_is_optimized()
    {
        $user = User::factory()->create();
        $game = Game::factory()->create();

        // Create a message with reasonable length
        $message = GameMessage::factory()->create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'message' => 'Test message content',
            'type' => 'chat',
        ]);

        $event = new MessageSent($message);
        $payload = $event->broadcastWith();

        $payloadSize = strlen(json_encode($payload));

        // MessageSent with GameMessageResource should be lightweight
        $this->assertLessThan(1024, $payloadSize, "MessageSent payload size ($payloadSize bytes) exceeds safe limit");

        // Verify resource structure
        $this->assertArrayHasKey('message', $payload);
        $this->assertArrayHasKey('user', $payload['message']);
        $this->assertArrayHasKey('id', $payload['message']['user']);
        $this->assertArrayHasKey('name', $payload['message']['user']);

        echo "MessageSent payload size: {$payloadSize} bytes\n";
    }
}
