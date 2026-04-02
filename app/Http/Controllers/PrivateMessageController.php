<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendMessageRequest;
use App\Http\Resources\ConversationResource;
use App\Http\Resources\PrivateMessageResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\GlobalMessageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PrivateMessageController extends Controller
{
    public function __construct(
        private GlobalMessageService $globalMessageService
    ) {}

    /**
     * Отправляет глобальное приватное сообщение
     */
    public function send(SendMessageRequest $request)
    {
        $validated = $request->validated();
        $recipient = User::findOrFail($validated['reply_to']);

        if (!$this->globalMessageService->canSendMessage(Auth::user(), $recipient)) {
            return back()->withErrors(['error' => 'Вы не можете отправить сообщение этому пользователю']);
        }

        $message = $this->globalMessageService->sendPrivateMessage(
            Auth::user(),
            $recipient,
            $validated['message']
        );

        if (!$message) {
            return back()->withErrors(['error' => 'Не удалось отправить сообщение']);
        }

        return back()->with('success', 'Сообщение отправлено');
    }

    /**
     * Получает список диалогов
     */
    public function conversations()
    {
        $conversations = $this->globalMessageService->getPrivateConversations(Auth::user());

        return ConversationResource::collection($conversations);
    }

    /**
     * Получает историю сообщений с конкретным пользователем
     */
    public function conversation(User $user)
    {
        $messages = $this->globalMessageService->getConversationHistory(Auth::user(), $user);

        return response()->json([
            'messages' => PrivateMessageResource::collection($messages),
            'partner' => new UserResource($user)
        ]);
    }

    /**
     * Поиск пользователей для отправки сообщений
     */
    public function searchUsers(Request $request)
    {
        $query = $request->get('q', '');
        
        if (strlen($query) < 2) {
            return response()->json(['users' => []]);
        }

        $users = User::where('name', 'LIKE', "%{$query}%")
            ->where('id', '!=', Auth::id())
            ->limit(10)
            ->get();

        return response()->json(['users' => UserResource::collection($users)]);
    }
} 