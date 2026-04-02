<?php

namespace Database\Factories;

use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Models\Game;
use App\Models\GamePlayer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\GameAction>
 */
class GameActionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'game_id' => Game::factory(),
            'player_id' => GamePlayer::factory(),
            'target_id' => null,
            'action_type' => $this->faker->randomElement([ActionType::VOTE, ActionType::KILL, ActionType::STAB, ActionType::EXECUTE, ActionType::PARDON]),
            'phase' => $this->faker->randomElement([GamePhase::DAY, GamePhase::EVENING, GamePhase::NIGHT]),
            'round' => 1,
            'performed_at' => now(),
        ];
    }

    /**
     * Indicate that the action is a vote.
     */
    public function vote(): static
    {
        return $this->state(fn (array $attributes) => [
            'action_type' => ActionType::VOTE,
            'phase' => GamePhase::DAY,
        ]);
    }

    /**
     * Indicate that the action is a kill (mafia).
     */
    public function kill(): static
    {
        return $this->state(fn (array $attributes) => [
            'action_type' => ActionType::KILL,
            'phase' => GamePhase::NIGHT,
        ]);
    }

    /**
     * Indicate that the action is a stab (maniac).
     */
    public function stab(): static
    {
        return $this->state(fn (array $attributes) => [
            'action_type' => ActionType::STAB,
            'phase' => GamePhase::NIGHT,
        ]);
    }
}
