<?php

namespace Tests\Unit\Services;

use App\Enums\ActionType;
use App\Enums\GameStatus;
use App\Models\User;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Resolvers\NightEffectResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Enums\GamePhase;
use App\Enums\Role;

class NightEffectResolverTest extends TestCase
{
    use RefreshDatabase;

    private NightEffectResolver $resolver;
    private Game $game;
    private GamePlayer $player1;
    private GamePlayer $player2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => 'night',
            'day_number' => 1,
        ]);

        $this->player1 = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'is_alive' => true,
            'role' => 'citizen'
        ]);

        $this->player2 = GamePlayer::factory()->create([
            'game_id' => $this->game->id,
            'is_alive' => true,
            'role' => 'mafia'
        ]);

        $this->resolver = app(NightEffectResolver::class);
    }

    public function test_no_actions_returns_peaceful_night_message()
    {
        $playerEffects = [];

        $result = $this->resolver->resolveEffects($playerEffects);
        $messages = $result['messages'];

        $this->assertCount(2, $result);
        $this->assertStringContainsString('Ночь прошла спокойно, никто не пострадал.', $messages[0]);
    }

    public function test_player_saved_by_doctor()
    {
        $playerEffects = [
            $this->player1->id => [
                'player' => $this->player1,
                'kill_attempts' => 1,
                'stab_attempts' => 0,
                'heal_attempts' => 1,
                'check_attempts' => 0,
                'killers' => ['Тестовый убийца (Мафия)'],
                'healers' => ['Тестовый доктор (Доктор)'],
                'checkers' => []
            ]
        ];

        $result = $this->resolver->resolveEffects($playerEffects);
        $messages = $result['messages'];

        $this->assertCount(2, $result);
        $this->assertStringContainsString($this->player1->user->name, $messages[0]);
        $this->assertStringContainsString('был спасён доктором', $messages[0]);
    }

    public function test_player_saved_by_komissar()
    {
        $playerEffects = [
            $this->player1->id => [
                'player' => $this->player1,
                'kill_attempts' => 1,
                'stab_attempts' => 0,
                'heal_attempts' => 0,
                'check_attempts' => 1,
                'killers' => ['Тестовый убийца (Мафия)'],
                'healers' => [],
                'checkers' => ['Тестовый комиссар (Комиссар)']
            ]
        ];

        $result = $this->resolver->resolveEffects($playerEffects);
        $messages = $result['messages'];

        $this->assertCount(2, $result);
        $this->assertStringContainsString($this->player1->user->name, $messages[0]);
        $this->assertStringContainsString('Комиссар предотвратил убийство', $messages[0]);
    }

    public function test_player_saved_by_both_doctor_and_komissar()
    {
        $playerEffects = [
            $this->player1->id => [
                'player' => $this->player1,
                'kill_attempts' => 1,
                'stab_attempts' => 0,
                'heal_attempts' => 1, // doctor
                'check_attempts' => 1, // komissar
                'killers' => ['Тестовый убийца (Мафия)'],
                'healers' => ['Тестовый доктор (Доктор)'],
                'checkers' => ['Тестовый комиссар (Комиссар)']
            ]
        ];

        $result = $this->resolver->resolveEffects($playerEffects);
        $messages = $result['messages'];

        $this->assertCount(2, $result); // Два сообщения для обоих спасителей
        $this->assertStringContainsString($this->player1->user->name, $messages[0]);
        $this->assertStringContainsString('был спасён доктором', $messages[0]);
        $this->assertStringContainsString('Комиссар также защищал', $messages[1]);
    }

    public function test_multiple_attacks_insufficient_protection()
    {
        $playerEffects = [
            $this->player1->id => [
                'player' => $this->player1,
                'kill_attempts' => 1,
                'stab_attempts' => 1,
                'heal_attempts' => 1,
                'check_attempts' => 0,
                'killers' => ['Убийца1 (Мафия)', 'Убийца2 (Маньяк)'],
                'healers' => ['Тестовый доктор (Доктор)'],
                'checkers' => []
            ]
        ];

        $result = $this->resolver->resolveEffects($playerEffects);
        $messages = $result['messages'];

        $this->assertCount(2, $result); // Сообщение о попытке спасения + смерть
        $this->assertStringContainsString('Доктор пытался спасти', $messages[0]);
    }

    public function test_komissar_check_only()
    {
        $playerEffects = [
            $this->player1->id => [
                'player' => $this->player1,
                'kill_attempts' => 0,
                'stab_attempts' => 0,
                'heal_attempts' => 0,
                'check_attempts' => 1,
                'killers' => [],
                'healers' => [],
                'checkers' => ['Тестовый комиссар (Комиссар)']
            ]
        ];

        $result = $this->resolver->resolveEffects($playerEffects);
        $messages = $result['messages'];

        $this->assertCount(2, $result); // Сообщение о проверке + мирная ночь
        $this->assertStringContainsString('Комиссар проверил', $messages[0]);
        $this->assertStringContainsString('Ночь прошла спокойно', $messages[1]);
    }

    public function test_doctor_heal_only()
    {
        $playerEffects = [
            $this->player1->id => [
                'player' => $this->player1,
                'kill_attempts' => 0,
                'stab_attempts' => 0,
                'heal_attempts' => 1,
                'check_attempts' => 0,
                'killers' => [],
                'healers' => ['Тестовый доктор (Доктор)'],
                'checkers' => []
            ]
        ];

        $result = $this->resolver->resolveEffects($playerEffects);
        $messages = $result['messages'];

        $this->assertCount(2, $result); // Сообщение о лечении + мирная ночь
        $this->assertStringContainsString('был посещён доктором', $messages[0]);
        $this->assertStringContainsString('Ночь прошла спокойно', $messages[1]);
    }

    public function test_death_type_determination_based_on_attackers()
    {
        $game = Game::factory()->create([
            'status' => GameStatus::IN_PROGRESS,
            'phase' => GamePhase::NIGHT,
        ]);

        // Тест: только мафия атакует
        $targetPlayer1 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);
        $targetPlayer1->load('user');

        $mafiaOnlyEffects = [
            $targetPlayer1->id => [
                'player' => $targetPlayer1,
                'kill_attempts' => 1,
                'stab_attempts' => 0,
                'heal_attempts' => 0,
                'check_attempts' => 0,
            ]
        ];

        $result = $this->resolver->resolveEffects($mafiaOnlyEffects);
        $this->assertCount(1, $result['deaths']);
        $this->assertEquals(ActionType::KILL, $result['deaths'][0]['type']);

        // Тест: только маньяк атакует
        $targetPlayer2 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);
        $targetPlayer2->load('user');

        $maniacOnlyEffects = [
            $targetPlayer2->id => [
                'player' => $targetPlayer2,
                'kill_attempts' => 0,
                'stab_attempts' => 1,
                'heal_attempts' => 0,
                'check_attempts' => 0,
            ]
        ];

        $result = $this->resolver->resolveEffects($maniacOnlyEffects);
        $this->assertCount(1, $result['deaths']);
        $this->assertEquals(ActionType::STAB, $result['deaths'][0]['type']);

        // Тест: и мафия, и маньяк атакуют
        $targetPlayer3 = GamePlayer::factory()->create([
            'game_id' => $game->id,
            'role' => Role::CITIZEN,
            'is_alive' => true
        ]);
        $targetPlayer3->load('user');

        $bothAttackEffects = [
            $targetPlayer3->id => [
                'player' => $targetPlayer3,
                'kill_attempts' => 1,
                'stab_attempts' => 1,
                'heal_attempts' => 0,
                'check_attempts' => 0,
            ]
        ];

        $result = $this->resolver->resolveEffects($bothAttackEffects);
        $this->assertCount(1, $result['deaths']);
        $this->assertEquals(ActionType::KILLED_BY_MAFIA_AND_MANIAC, $result['deaths'][0]['type']);
    }
}
