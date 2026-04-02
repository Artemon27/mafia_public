<?php

namespace Tests\Unit\Resources;

use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;
use App\Enums\Role;
use App\Enums\GameStatus;
use App\Enums\GamePhase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Illuminate\Http\Request;

class GameResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_game_resource_collection_hides_roles_properly()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Создаем игру в ожидании
        $waitingGame = Game::factory()->create([
            'status' => GameStatus::WAITING,
        ]);

        // Создаем игру в процессе
        $activeGame = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::DAY,
        ]);

        // Добавляем игрока в активную игру
        GamePlayer::factory()->create([
            'game_id' => $activeGame->id,
            'user_id' => $user->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        // Добавляем другого игрока в активную игру
        GamePlayer::factory()->create([
            'game_id' => $activeGame->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $games = collect([$waitingGame->load(['players.user']), $activeGame->load(['players.user'])]);

        $resource = GameResource::collection($games);
        $request = new Request();
        $response = $resource->toArray($request);

        $this->assertIsArray($response);
        $this->assertCount(2, $response);

        // Проверяем что роли скрыты правильно
        $activeGameData = collect($response)->firstWhere('id', $activeGame->id);
        $this->assertNotNull($activeGameData);

        // Проверяем, что игрок видит свою роль но не роль мафии
        $currentPlayerData = collect($activeGameData['players'])->firstWhere('user_id', $user->id);
        $mafiaPlayerData = collect($activeGameData['players'])->firstWhere('role', 'mafia');

        $this->assertEquals('citizen', $currentPlayerData['role']);
        $this->assertNull($mafiaPlayerData['role'] ?? null); // Роль мафии должна быть скрыта
    }

    public function test_game_resource_preserves_meta_information()
    {
        $games = Game::factory()->count(3)->create();

        $resource = GameResource::collection($games)->additional([
            'meta' => [
                'total_games' => $games->count(),
                'test_flag' => true,
            ]
        ]);

        $request = new Request();
        $response = $resource->toArray($request);

        $this->assertArrayHasKey('data', $response);
        $this->assertArrayHasKey('meta', $response);
        $this->assertEquals(3, $response['meta']['total_games']);
        $this->assertTrue($response['meta']['test_flag']);
    }

    public function test_game_resource_single_instance_works()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::DAY,
        ]);

        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'role' => Role::DOCTOR,
            'is_alive' => true
        ]);

        $game->load(['players.user']);

        $resource = new GameResource($game);
        $request = new Request();
        $response = $resource->toArray($request);

        $this->assertIsArray($response);
        $this->assertEquals($game->id, $response['id']);
        $this->assertArrayHasKey('players', $response);

        // Проверяем что игрок видит свою роль
        $currentPlayerData = collect($response['players'])->firstWhere('user_id', $user->id);
        $this->assertEquals('doctor', $currentPlayerData['role']);
    }
}
