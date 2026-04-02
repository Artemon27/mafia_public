<?php

namespace Database\Factories;

use App\Enums\GamePhase;
use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\GameMessage>
 */
class GameMessageFactory extends Factory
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
            'message' => $this->faker->sentence(),
            'type' => 'chat',
            'phase' => $this->faker->randomElement([GamePhase::DAY, GamePhase::EVENING, GamePhase::NIGHT]),
        ];
    }

    /**
     * Indicate that the message is a system message.
     */
    public function system(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => null,
            'type' => 'system',
            'message' => $this->faker->randomElement([
                'Игра началась!',
                'Наступает ночь...',
                'Игрок был убит',
                'Голосование началось'
            ]),
        ]);
    }
}
