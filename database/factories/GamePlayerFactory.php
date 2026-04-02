<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\GamePlayer>
 */
class GamePlayerFactory extends Factory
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
            'user_id' => User::factory(),
            'role' => null,
            'start_role' => null,
            'is_alive' => true,
            'is_bot' => false,
            'is_checked' => false,
            'joined_at' => now(),
            'eliminated_at' => null,
            'elimination_reason' => null,
        ];
    }

    /**
     * Indicate that the player is dead.
     */
    public function dead(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_alive' => false,
            'eliminated_at' => now(),
            'elimination_reason' => 'killed',
        ]);
    }

    /**
     * Indicate that the player is a bot.
     */
    public function bot(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_bot' => true,
        ]);
    }

    /**
     * Set a specific role for the player.
     */
    public function role(string $role): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => $role,
            'start_role' => $role,
        ]);
    }

    /**
     * Indicate that the player has been checked by komissar.
     */
    public function checked(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_checked' => true,
        ]);
    }
}
