<?php

namespace Tests\Unit\Resources;

use App\Enums\GameStatus;
use App\Enums\Role;
use App\Http\Resources\GamePlayerResource;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;
use App\Enums\GamePhase;

class GamePlayerResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_shows_all_roles_when_game_is_finished()
    {
        // Создаем пользователя и авторизуем его
        $user = User::factory()->create();
        Auth::login($user);

        // Создаем завершенную игру
        $game = Game::factory()->create([
            'status' => GameStatus::FINISHED,
        ]);

        // Создаем игрока с ролью мафии
        $player = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'user_id' => $user->id,
        ]);

        // Создаем ресурс
        $resource = new GamePlayerResource($player);
        $request = new Request();

        // Получаем массив данных
        $data = $resource->toArray($request);

        // Проверяем, что роль отображается
        $this->assertEquals('mafia', $data['role']);
    }

    public function test_hides_roles_during_active_game()
    {
        // Создаем двух пользователей
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        Auth::login($user1);

        // Создаем активную игру
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
        ]);

        // Создаем игроков
        $player1 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'user_id' => $user1->id,
        ]);

        $player2 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'user_id' => $user2->id,
        ]);

        // Проверяем, что игрок видит свою роль
        $resource1 = new GamePlayerResource($player1);
        $data1 = $resource1->toArray(new Request());
        $this->assertEquals('citizen', $data1['role']);

        // Проверяем, что игрок НЕ видит чужую роль (если это не особый случай)
        $resource2 = new GamePlayerResource($player2);
        $data2 = $resource2->toArray(new Request());
        $this->assertNull($data2['role']); // Роль скрыта
    }

    public function test_shows_own_role_during_active_game()
    {
        // Создаем пользователя и авторизуем его
        $user = User::factory()->create();
        Auth::login($user);

        // Создаем активную игру
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
        ]);

        // Создаем игрока
        $player = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'user_id' => $user->id,
        ]);

        // Создаем ресурс
        $resource = new GamePlayerResource($player);
        $data = $resource->toArray(new Request());

        // Проверяем, что игрок видит свою роль
        $this->assertEquals('mafia', $data['role']);
    }

    public function test_player_can_see_own_role()
    {
        $user = User::factory()->create();
        $game = Game::factory()->create(['status' => GameStatus::IN_PROGRESS]);
        $player = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $resource = (new GamePlayerResource($player))->forUser($user);
        $array = $resource->toArray(request());

        $this->assertEquals('citizen', $array['role']);
    }

    public function test_player_cannot_see_other_alive_player_role_by_default()
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $game = Game::factory()->create(['status' => GameStatus::IN_PROGRESS]);

        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $user1->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $player2 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $user2->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $resource = (new GamePlayerResource($player2))->forUser($user1);
        $array = $resource->toArray(request());

        $this->assertNull($array['role']);
    }

    public function test_player_can_see_dead_player_role()
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $game = Game::factory()->create(['status' => GameStatus::IN_PROGRESS]);

        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $user1->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $deadPlayer = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $user2->id,
            'role' => Role::MAFIA,
            'is_alive' => false
        ]);

        $resource = (new GamePlayerResource($deadPlayer))->forUser($user1);
        $array = $resource->toArray(request());

        $this->assertEquals('mafia', $array['role']);
    }

    public function test_komissar_can_see_checked_player_role()
    {
        $komissarUser = User::factory()->create();
        $targetUser = User::factory()->create();
        $game = Game::factory()->create(['status' => GameStatus::IN_PROGRESS]);

        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $komissarUser->id,
            'role' => Role::KOMISSAR,
            'is_alive' => true
        ]);

        $checkedPlayer = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $targetUser->id,
            'role' => Role::MAFIA,
            'is_alive' => true,
            'is_checked' => true
        ]);

        $resource = (new GamePlayerResource($checkedPlayer))->forUser($komissarUser);
        $array = $resource->toArray(request());

        $this->assertEquals('mafia', $array['role']);
    }

    public function test_mafia_can_see_other_mafia_role()
    {
        $mafia1User = User::factory()->create();
        $mafia2User = User::factory()->create();
        $game = Game::factory()->create(['status' => GameStatus::IN_PROGRESS]);

        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $mafia1User->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $mafia2Player = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $mafia2User->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $resource = (new GamePlayerResource($mafia2Player))->forUser($mafia1User);
        $array = $resource->toArray(request());

        $this->assertEquals('mafia', $array['role']);
    }

    public function test_all_roles_visible_when_game_finished()
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $game = Game::factory()->create(['status' => GameStatus::FINISHED]);

        GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $user1->id,
            'role' => Role::CITIZEN,
            'is_alive' => false
        ]);

        $player2 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $user2->id,
            'role' => Role::MAFIA,
            'is_alive' => false
        ]);

        $resource = (new GamePlayerResource($player2))->forUser($user1);
        $array = $resource->toArray(request());

        $this->assertEquals('mafia', $array['role']);
    }

    public function test_non_participant_cannot_see_roles()
    {
        $outsideUser = User::factory()->create();
        $playerUser = User::factory()->create();
        $game = Game::factory()->create(['status' => GameStatus::IN_PROGRESS]);

        $player = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $playerUser->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $resource = (new GamePlayerResource($player))->forUser($outsideUser);
        $array = $resource->toArray(request());

        $this->assertNull($array['role']);
    }

    public function test_resource_handles_null_user()
    {
        $playerUser = User::factory()->create();
        $game = Game::factory()->create(['status' => GameStatus::IN_PROGRESS]);

        $player = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $playerUser->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $resource = (new GamePlayerResource($player))->forUser(null);
        $array = $resource->toArray(request());

        $this->assertNull($array['role']);
    }
}
