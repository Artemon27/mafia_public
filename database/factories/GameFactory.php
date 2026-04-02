<?php

namespace Database\Factories;

use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\GameType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Game>
 */
class GameFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => implode(' ', $this->faker->words(3)),
            'creator_id' => User::factory(),
            'game_type' => GameType::CLASSIC,
            'status' => GameStatus::WAITING,
            'phase' => null,
            'choose_role' => false,
            'total_players' => $this->faker->numberBetween(4, 16),
            'max_players' => $this->faker->numberBetween(4, 16),
            'current_players' => $this->faker->numberBetween(1, 4),
            'with_bots' => $this->faker->boolean(30), // 30% chance with bots
            'settings' => null,
            'phase_started_at' => null,
            'started_at' => null,
            'finished_at' => null,
            'winner' => null,
            'revision' => 1,
        ];
    }

    /**
     * Indicate that the game is in progress.
     */
    public function inProgress(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => GameStatus::IN_PROGRESS,
            'phase' => $this->faker->randomElement([GamePhase::DAY, GamePhase::EVENING, GamePhase::NIGHT]),
            'started_at' => now()->subMinutes($this->faker->numberBetween(1, 60)),
            'phase_started_at' => now()->subMinutes($this->faker->numberBetween(1, 10)),
        ]);
    }

    /**
     * Indicate that the game is finished.
     */
    public function finished(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => GameStatus::FINISHED,
            'phase' => null,
            'started_at' => now()->subHours($this->faker->numberBetween(1, 24)),
            'finished_at' => now()->subMinutes($this->faker->numberBetween(5, 60)),
            'winner' => $this->faker->randomElement(['citizens', 'mafia', 'maniac']),
        ]);
    }

    /**
     * Indicate that the game has bots enabled.
     */
    public function withBots(): static
    {
        return $this->state(fn (array $attributes) => [
            'with_bots' => true,
        ]);
    }

    /**
     * Indicate that the game has full players.
     */
    public function full(): static
    {
        return $this->state(fn (array $attributes) => [
            'current_players' => $attributes['max_players'],
        ]);
    }
}
