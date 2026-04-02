<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\GameController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LobbyController;
use App\Http\Controllers\PrivateMessageController;
use Illuminate\Support\Facades\Broadcast;

// Health check endpoint for deployment
Route::get('/up', function () {
    return response()->json([
        'status' => 'ok',
        'timestamp' => now(),
        'app' => config('app.name')
    ]);
});

Route::get('/', [HomeController::class, 'index'])->name('home');
Broadcast::routes(['middleware' => ['auth']]);

// Game routes - только для авторизованных пользователей
Route::middleware(['auth'])->group(function () {
    Route::get('/games', [LobbyController::class, 'lobby'])->name('game.lobby');
    Route::get('/games/lobby-updates', [LobbyController::class, 'getLobbyUpdates'])->name('game.lobby-updates');
    Route::get('/games/user-games', [LobbyController::class, 'getUserGames'])->name('game.user-games');
    Route::post('/lobby/message', [LobbyController::class, 'sendLobbyMessage'])->name('lobby.message');
});

Route::middleware(['auth'])->group(function () {
    // Authenticated game routes
    Route::post('/games', [GameController::class, 'create'])->name('game.create');
    Route::get('/games/{game}', [GameController::class, 'show'])->name('game.show');
    Route::post('/games/{game}/join', [GameController::class, 'join'])->name('game.join');
    Route::post('/games/{game}/add-bot', [GameController::class, 'addBot'])->name('game.add-bot');
    Route::post('/games/{game}/start', [GameController::class, 'start'])->name('game.start');
    Route::post('/games/{game}/select-role', [GameController::class, 'selectRole'])->name('game.select-role');
    Route::post('/games/{game}/vote', [GameController::class, 'vote'])->name('game.vote');
    Route::post('/games/{game}/execute-vote', [GameController::class, 'executeVote'])->name('game.execute-vote');
    Route::post('/games/{game}/night-action', [GameController::class, 'nightAction'])->name('game.night-action');
    Route::get('/games/{game}/updates', [GameController::class, 'updates'])->name('game.updates');
    Route::post('/games/{game}/message', [GameController::class, 'sendMessage'])->name('game.message');

    // Private messages routes
    Route::post('/private-messages/send', [PrivateMessageController::class, 'send'])->name('private-messages.send');
    Route::get('/private-messages/conversations', [PrivateMessageController::class, 'conversations'])->name('private-messages.conversations');
    Route::get('/private-messages/conversation/{user}', [PrivateMessageController::class, 'conversation'])->name('private-messages.conversation');
    Route::get('/private-messages/search-users', [PrivateMessageController::class, 'searchUsers'])->name('private-messages.search-users');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
