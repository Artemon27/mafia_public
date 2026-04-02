<?php

namespace Tests\Unit\Services\Roles;

use App\Services\Roles\MafiaRole;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameAction;
use App\Models\User;
use App\Enums\Role;
use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\GameStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MafiaRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_mafia_voting_with_majority()
    {
        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
            'day_number' => 1
        ]);

        // Создаем игроков
        $victim1 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $victim2 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $mafia1 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $mafia2 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $mafia3 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        // Создаем действия: 2 голоса за victim1, 1 голос за victim2
        GameAction::create([
            'game_id' => $game->id,
            'player_id' => $mafia1->id,
            'target_id' => $victim1->id,
            'action_type' => ActionType::KILL->value,
            'phase' => GamePhase::NIGHT->value,
            'round' => 1,
            'performed_at' => now()
        ]);

        GameAction::create([
            'game_id' => $game->id,
            'player_id' => $mafia2->id,
            'target_id' => $victim1->id,
            'action_type' => ActionType::KILL->value,
            'phase' => GamePhase::NIGHT->value,
            'round' => 1,
            'performed_at' => now()
        ]);

        GameAction::create([
            'game_id' => $game->id,
            'player_id' => $mafia3->id,
            'target_id' => $victim2->id,
            'action_type' => ActionType::KILL->value,
            'phase' => GamePhase::NIGHT->value,
            'round' => 1,
            'performed_at' => now()
        ]);

        // Инициализируем массив эффектов
        $playerEffects = [
            $victim1->id => [
                'player' => $victim1,
                'kill_attempts' => 0,
                'stab_attempts' => 0,
                'heal_attempts' => 0,
                'killers' => [],
                'healers' => []
            ],
            $victim2->id => [
                'player' => $victim2,
                'kill_attempts' => 0,
                'stab_attempts' => 0,
                'heal_attempts' => 0,
                'killers' => [],
                'healers' => []
            ]
        ];

        // Выполняем обработку
        $mafiaRole = new MafiaRole();
        $mafiaRole->processNightEffects($game, $playerEffects);

        // Проверяем результат: должна быть атака только на victim1 (больше голосов)
        $this->assertEquals(1, $playerEffects[$victim1->id]['kill_attempts'], 'Victim1 should have 1 kill attempt');
        $this->assertEquals(0, $playerEffects[$victim2->id]['kill_attempts'], 'Victim2 should have 0 kill attempts');
        $this->assertNotEmpty($playerEffects[$victim1->id]['killers'], 'Victim1 should have killers list');
        $this->assertEmpty($playerEffects[$victim2->id]['killers'], 'Victim2 should have empty killers list');
    }

    public function test_mafia_voting_with_tie_chooses_random()
    {
        // Создаем игру
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
            'day_number' => 1
        ]);

        // Создаем игроков
        $victim1 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $victim2 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);

        $mafia1 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        $mafia2 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::MAFIA,
            'is_alive' => true
        ]);

        // Создаем действия: по 1 голосу за каждого (ничья)
        GameAction::create([
            'game_id' => $game->id,
            'player_id' => $mafia1->id,
            'target_id' => $victim1->id,
            'action_type' => ActionType::KILL->value,
            'phase' => GamePhase::NIGHT->value,
            'round' => 1,
            'performed_at' => now()
        ]);

        GameAction::create([
            'game_id' => $game->id,
            'player_id' => $mafia2->id,
            'target_id' => $victim2->id,
            'action_type' => ActionType::KILL->value,
            'phase' => GamePhase::NIGHT->value,
            'round' => 1,
            'performed_at' => now()
        ]);

        // Инициализируем массив эффектов
        $playerEffects = [
            $victim1->id => [
                'player' => $victim1,
                'kill_attempts' => 0,
                'stab_attempts' => 0,
                'heal_attempts' => 0,
                'killers' => [],
                'healers' => []
            ],
            $victim2->id => [
                'player' => $victim2,
                'kill_attempts' => 0,
                'stab_attempts' => 0,
                'heal_attempts' => 0,
                'killers' => [],
                'healers' => []
            ]
        ];

        // Выполняем обработку несколько раз, чтобы проверить случайность
        $results = [];
        for ($i = 0; $i < 20; $i++) {
            $testEffects = $playerEffects; // Копируем массив для каждого теста
            $mafiaRole = new MafiaRole();
            $mafiaRole->processNightEffects($game, $testEffects);

            // Определяем кого выбрали
            if ($testEffects[$victim1->id]['kill_attempts'] > 0) {
                $results[] = 'victim1';
            } elseif ($testEffects[$victim2->id]['kill_attempts'] > 0) {
                $results[] = 'victim2';
            }
        }

        // Проверяем что выбирались оба варианта (случайность работает)
        $victim1Count = count(array_filter($results, fn($r) => $r === 'victim1'));
        $victim2Count = count(array_filter($results, fn($r) => $r === 'victim2'));

        $this->assertTrue($victim1Count > 0, 'Victim1 should be chosen sometimes');
        $this->assertTrue($victim2Count > 0, 'Victim2 should be chosen sometimes');
        $this->assertEquals(20, $victim1Count + $victim2Count, 'Total choices should equal iterations');
    }
}
