<?php

namespace App\Http\Controllers;

use App\Enums\GameStatus;
use App\Enums\MessageType;
use App\Http\Requests\SendMessageRequest;
use App\Models\Game;
use App\Models\GameMessage;
use App\Models\User;
use App\Services\GameMessageService;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use App\Http\Resources\GameResource;
use App\Http\Resources\GameMessageResource;
use App\Http\Resources\UserResource;

class LobbyController extends Controller
{
    public function __construct(
        private GameMessageService $gameMessageService
    ) {}

    public function lobby()
    {
        $games = Game::with(['creator', 'players.user'])
            ->where('status', GameStatus::WAITING)
            ->orderBy('created_at', 'desc')
            ->get();

        $onlineUsers = User::where('updated_at', '>=', now()->subMinutes(10))
            ->where('email', 'not like', '%@bot.local')
            ->orderBy('updated_at', 'desc')
            ->get();

        // Получаем последние сообщения лобби
        $lobbyMessages = GameMessage::with('user')
            ->whereNull('game_id')
            ->where('type', 'lobby')
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get()
            ->reverse()
            ->values();

        return Inertia::render('Game/Lobby', [
            'games' => GameResource::collection($games),
            'onlineUsers' => UserResource::collection($onlineUsers),
            'lobbyMessages' => GameMessageResource::collection($lobbyMessages)
        ]);
    }

    public function index()
    {
        $games = Game::with(['creator', 'players.user'])
            ->whereIn('status', [GameStatus::WAITING, GameStatus::IN_PROGRESS])
            ->orderBy('created_at', 'desc')
            ->get();

        return Inertia::render('Game/Index', [
            'games' => GameResource::collection($games)
        ]);
    }

    public function getLobbyUpdates()
    {
        $games = Game::with(['creator', 'players.user'])
            ->where('status', GameStatus::WAITING)
            ->orderBy('created_at', 'desc')
            ->get();

        $onlineUsers = User::where('updated_at', '>=', now()->subMinutes(10))
            ->where('email', 'not like', '%@bot.local')
            ->orderBy('updated_at', 'desc')
            ->get();

        // Получаем последние сообщения лобби
        $lobbyMessages = GameMessage::with('user')
            ->whereNull('game_id')
            ->where('type', 'lobby')
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get()
            ->reverse()
            ->values();

        return response()->json([
            'games' => GameResource::collection($games),
            'onlineUsers' => UserResource::collection($onlineUsers),
            'lobbyMessages' => GameMessageResource::collection($lobbyMessages)
        ]);
    }

    public function sendLobbyMessage(SendMessageRequest $request)
    {
        try {
            $validated = $request->validated();
            $this->gameMessageService->sendLobbyMessage(
                Auth::user(),
                $validated['message'],
                MessageType::LOBBY,
                $validated['is_private'] ?? false,
                $validated['reply_to'] ?? null
            );
            return back();
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function getUserGames()
    {
        $user = Auth::user();

        $userGames = Game::with(['creator', 'players.user'])
            ->whereHas('players', function ($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->whereIn('status', [GameStatus::WAITING, GameStatus::IN_PROGRESS])
            ->orderBy('updated_at', 'desc')
            ->get();

        return GameResource::collection($userGames)
            ->additional([
                'meta' => [
                    'total_games' => $userGames->count(),
                    'user_id' => $user->id,
                ]
            ]);
    }
}
