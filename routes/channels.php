<?php

use Illuminate\Support\Facades\Broadcast;
use App\Models\GamePlayer;

// Общий персональный канал пользователя (Laravel по умолчанию)
// Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
//     return (int) $user->id === (int) $id;
// });

// 🔒 Приватный канал пользователя для личных сообщений
Broadcast::channel('user.{userId}.private', function ($user, $userId) {
    return (int) $user->id === (int) $userId;
});

// 🎯 Специализированный канал: пользователь + конкретная игра
Broadcast::channel('user.{userId}.game.{gameId}', function ($user, $userId, $gameId) {
    // Пользователь может слушать только свой канал
    if ((int) $user->id !== (int) $userId) {
        return false;
    }

    // И только если он участник этой игры
    return GamePlayer::where('game_id', $gameId)
        ->where('user_id', $user->id)
        ->exists();
});

// Публичный канал лобби - доступен всем аутентифицированным пользователям
Broadcast::channel('lobby', function ($user) {
    return $user !== null;
});

// 📢 Публичный канал игры - доступен участникам игры
Broadcast::channel('game.{gameId}', function ($user, $gameId) {
    // Только участники игры могут слушать этот канал
    return GamePlayer::where('game_id', $gameId)
        ->where('user_id', $user->id)
        ->exists();
});