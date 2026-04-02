<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;

class GameSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Создаем тестовых пользователей если их нет
        $users = User::all();
        if ($users->count() < 5) {
            for ($i = $users->count(); $i < 10; $i++) {
                User::create([
                    'name' => "Игрок{$i}",
                    'email' => "player{$i}@example.com",
                    'password' => bcrypt('password'),
                    'email_verified_at' => now(),
                ]);
            }
            $users = User::all();
        }

        // Создаем тестовые игры
        $games = [
            [
                'name' => 'Классическая игра',
                'max_players' => 8,
                'current_players' => 3,
                'with_bots' => false,
            ],
            [
                'name' => 'Быстрая партия',
                'max_players' => 6,
                'current_players' => 2,
                'with_bots' => true,
            ],
            [
                'name' => 'Большая игра',
                'max_players' => 12,
                'current_players' => 5,
                'with_bots' => false,
            ],
            [
                'name' => 'Новичкам',
                'max_players' => 8,
                'current_players' => 1,
                'with_bots' => true,
            ],
        ];

        foreach ($games as $gameData) {
            $creator = $users->random();

            $game = Game::create([
                'name' => $gameData['name'],
                'creator_id' => $creator->id,
                'max_players' => $gameData['max_players'],
                'current_players' => $gameData['current_players'],
                'status' => 'lobby',
                'with_bots' => $gameData['with_bots']
            ]);

            // Добавляем создателя как игрока
            GamePlayer::create([
                'game_id' => $game->id,
                'user_id' => $creator->id,
                'joined_at' => now(),
            ]);

            // Добавляем других игроков
            $otherUsers = $users->where('id', '!=', $creator->id)->random($gameData['current_players'] - 1);
            foreach ($otherUsers as $user) {
                GamePlayer::create([
                    'game_id' => $game->id,
                    'user_id' => $user->id,
                    'joined_at' => now(),
                ]);
            }
        }
    }
}
