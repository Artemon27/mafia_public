<?php

namespace App\Http\Controllers;

use App\Enums\ActionType;
use App\Enums\GameStatus;
use App\Enums\Role;
use App\Http\Requests\CreateGameRequest;
use App\Http\Requests\GameActionRequest;
use App\Http\Requests\SelectRoleRequest;
use App\Http\Requests\SendMessageRequest;
use App\Models\Game;
use App\Services\GameService;
use App\Managers\RoleManager;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use App\Http\Resources\GameResource;

class GameController extends Controller
{
    public function __construct(
        private GameService $gameService,
        private RoleManager $roleManager
    ) {}

    public function create(CreateGameRequest $request)
    {
        try {
            $game = $this->gameService->createGame(
                $request->validatedWithEnums(),
                Auth::user()
            );

            return redirect()->route('game.show', $game);
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function show(Game $game)
    {
        $game->load(['players.user', 'creator']);

        // Загружаем отфильтрованные сообщения для текущего пользователя
        $game->setRelation('messages', $game->messagesForUser(Auth::id())->get());

        // Загружаем действия текущей фазы вручную для надежности
        $currentPhaseActions = $game->actions()
            ->with(['player.user', 'target.user'])
            ->where('round', $game->day_number ?: 1)
            ->where('phase', $game->phase ?: 'day')
            ->get();

        $game->setRelation('currentPhaseActions', $currentPhaseActions);

        $currentPlayer = $game->players()->with('user')->where('user_id', Auth::id())->first();

        if (!$currentPlayer) {
            return redirect()->route('game.lobby')->with('error', 'Вы не участвуете в этой игре');
        }

        // В лобби роль должна быть скрыта
        if ($game->status === GameStatus::WAITING) {
            $currentPlayer->role = Role::UNASSIGNED;
        }

        // Используем GameResource, который уже содержит правильную логику видимости ролей
        return Inertia::render('Game/Show', [
            'game' => (new GameResource($game))->forUser(Auth::user()),
            'currentPlayer' => $currentPlayer,
            'canStart' => $game->canStart() && $game->creator_id === Auth::id(),
        ]);
    }

    public function join(Game $game)
    {
        $currentPlayer = $game->players()->with('user')->where('user_id', Auth::id())->first();

        if ($currentPlayer) {
            return redirect()->route('game.show', $game);
        }

        try {
            $player = $this->gameService->joinGame($game, Auth::user());
            return redirect()->route('game.show', $game);
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function start(Game $game)
    {
        if ($game->creator_id !== Auth::id()) {
            return back()->withErrors(['error' => 'Только создатель может начать игру']);
        }

        try {
            $this->gameService->startGame($game);
            return back()->with('success', 'Игра началась!');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function selectRole(SelectRoleRequest $request, Game $game)
    {
        try {
            $selectedRole = $this->gameService->selectRoleCard($game, Auth::user(), $request->getCardIndex());
            return back()->with([
                'success' => 'Роль успешно выбрана',
                'selected_role' => $selectedRole
            ]);
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function addBot(Game $game)
    {
        // Проверяем права доступа
        if ($game->creator_id !== Auth::id()) {
            return back()->withErrors(['error' => 'Только создатель может добавлять ботов']);
        }

        try {
            $this->gameService->addBotToGame($game, autoStart: true);

            // Проверяем, началась ли игра после добавления бота
            $game->refresh();
            if ($game->status === GameStatus::IN_PROGRESS) {
                return back()->with('success', 'Бот добавлен! Игра началась автоматически!');
            } else {
                return back()->with('success', 'Бот добавлен в игру');
            }
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function sendMessage(SendMessageRequest $request, Game $game)
    {
        try {
            $validated = $request->validated();
            $this->gameService->sendMessage(
                $game,
                Auth::user(),
                $validated['message'],
                $validated['is_private'] ?? false,
                $validated['reply_to'] ?? null
            );
            return back();
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function vote(GameActionRequest $request, Game $game)
    {
        try {
            $this->gameService->performAction(
                $game,
                Auth::user(),
                ActionType::VOTE,
                $request->validated()['target_id'] ?? null
            );
            return back();
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function nightAction(GameActionRequest $request, Game $game)
    {
        try {
            $player = $game->players()->where('user_id', Auth::id())->first();

            if (!$player) {
                return back()->withErrors(['error' => 'Игрок не найден']);
            }

            // Получаем тип действия через RoleManager
            $actionType = $this->roleManager->getNightActionType($player->role);

            if ($actionType === ActionType::NONE) {
                return back()->withErrors(['error' => 'Ваша роль не может совершать ночные действия']);
            }

            $this->gameService->performAction(
                $game,
                Auth::user(),
                $actionType,
                $request->validated()['target_id'] ?? null
            );
            return back();
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function executeVote(GameActionRequest $request, Game $game)
    {
        try {
            $actionType = $request->validated()['execute']
                ? ActionType::EXECUTE
                : ActionType::PARDON;

            $this->gameService->performAction(
                game: $game,
                user: Auth::user(),
                actionType: $actionType
            );
            return back();
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function updates(Game $game)
    {
        // Загружаем необходимые данные
        $game->load([
            'players.user',
            'creator'
        ]);

        // Загружаем отфильтрованные сообщения для текущего пользователя
        $game->setRelation('messages', $game->messagesForUser(Auth::id())->get());

        // Загружаем действия текущей фазы вручную для надежности
        $currentPhaseActions = $game->actions()
            ->with(['player.user', 'target.user'])
            ->where('round', $game->day_number ?: 1)
            ->where('phase', $game->phase ?: 'day')
            ->get();

        $game->setRelation('currentPhaseActions', $currentPhaseActions);

        $currentPlayer = $game->players()->with('user')->where('user_id', Auth::id())->first();

        if (!$currentPlayer) {
            return response()->json(['error' => 'Вы не участвуете в этой игре'], 403);
        }

        // В лобби роль должна быть скрыта
        if ($game->status === GameStatus::WAITING) {
            $currentPlayer->role = Role::UNASSIGNED;
        }

        // Используем GameResource для оптимизированного ответа
        return response()->json([
            'game' => (new GameResource($game))->forUser(Auth::user()),
            'currentPlayer' => $currentPlayer,
            'timestamp' => now()->toISOString()
        ]);
    }
}
