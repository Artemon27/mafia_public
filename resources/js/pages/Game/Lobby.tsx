import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Game, User, SharedData } from '@/types';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Users, Crown } from 'lucide-react';
import { GameHeader } from '@/components/game-header';
import { GameChat } from '@/components/game-chat';
import GameCreateForm from '@/components/game-create-form';
import { messageQueue } from '@/utils/messageQueue';
import { useLobby } from '@/hooks/useLobbyQuery';
import { useLobbyWebSocket } from '@/hooks/useLobbyWebSocket';
import { useUserGames } from '@/hooks/useGameQuery';

interface Props {
    games: Game[] | { data: Game[] };
    onlineUsers: User[] | { data: User[] };
    lobbyMessages: any[] | { data: any[] };
}

// Утилитарная функция для извлечения данных из ресурсов
const extractData = <T,>(data: T[] | { data: T[] }): T[] => {
    if (Array.isArray(data)) return data;
    if (data && typeof data === 'object' && 'data' in data && Array.isArray(data.data)) return data.data;
    return [];
};

export default function GameLobby({ games: initialGames, onlineUsers: initialOnlineUsers, lobbyMessages: initialLobbyMessages }: Props) {
    const { props } = usePage<SharedData>();
    const currentUserId = props.auth.user.id;

    // ========================================
    // React Query hooks
    // ========================================
    const { data: lobbyData } = useLobby({
        games: extractData(initialGames),
        onlineUsers: extractData(initialOnlineUsers),
        lobbyMessages: extractData(initialLobbyMessages),
    });

    const { data: userGames = [] } = useUserGames();

    // ========================================
    // WebSocket integration
    // ========================================
    useLobbyWebSocket({
        currentUserId,
    });

    // ========================================
    // Local state
    // ========================================
    const [showCreateForm, setShowCreateForm] = useState(false);
    const [chatSelectedUser, setChatSelectedUser] = useState<{id: number, name: string} | null>(null);

    // Извлекаем данные из lobbyData
    const games = lobbyData?.games || [];
    const onlineUsers = lobbyData?.onlineUsers || [];
    const lobbyMessages = lobbyData?.lobbyMessages || [];

    // ========================================
    // Handlers
    // ========================================

    const handleJoinGame = (gameId: number) => {
        router.post(`/games/${gameId}/join`);
    };

    const handleGameChange = (gameId: string) => {
        const selectedGame = userGames.find(g => g.id.toString() === gameId);
        if (selectedGame) {
            router.visit(`/games/${selectedGame.id}`);
        }
    };

    const getGameTypeLabel = (maxPlayers: number) => {
        if (maxPlayers <= 6) return 'Классика';
        if (maxPlayers <= 10) return 'Стенки';
        return 'Текущие';
    };

    const getGameSettings = (game: Game) => {
        const settings = [];
        const withBots = game.with_bots;
        if (game.current_players === 0) settings.push('Закрытая игра');
        else if (withBots) settings.push('Игра с ботами');
        else settings.push('Игра без ботов');

        settings.push(`${game.current_players}000$`);
        settings.push(`${game.current_players}`);
        settings.push(`${Math.floor(game.max_players / 2)}`);

        return settings;
    };

    // Функция для подсветки упоминаний в сообщениях лобби
    const highlightMentions = (text: string) => {
        const playerNames = onlineUsers.map(u => u.name);
        let highlightedText = text;

        playerNames.forEach(name => {
            const regex = new RegExp(`\\b${name}\\b`, 'gi');
            highlightedText = highlightedText.replace(regex, `<span class="bg-red-800 text-red-200 px-1 rounded">${name}</span>`);
        });

        return highlightedText;
    };

    // Функция для обработки двойного клика по пользователю в списке
    const handleUserDoubleClick = (user: User) => {
        if (user.id === currentUserId) return; // Не выбираем самого себя

        setChatSelectedUser({
            id: user.id,
            name: user.name
        });
        console.log('Выбран пользователь для личного сообщения:', user.name);
    };

    return (
        <>
            <Head title="Лобби игр" />

            <div className="min-h-screen bg-gradient-to-br from-black via-gray-900 to-red-950 text-white">
                {/* Header */}
                <GameHeader
                    currentTab="lobby"
                    userGames={userGames}
                    onGameChange={handleGameChange}
                />

                <div className="flex h-[calc(100vh-60px)]">
                    {/* Left Panel - Game List */}
                    <div className="w-96 bg-gray-900 border-r border-red-800 flex flex-col">
                        {/* Game Type Tabs */}
                        <div className="flex bg-gray-800">
                            <button className="flex-1 px-4 py-3 bg-red-800 text-white font-medium border-r border-red-700">
                                Классика
                            </button>
                            <button className="flex-1 px-4 py-3 text-gray-300 hover:bg-red-800 border-r border-red-700">
                                Стенки
                            </button>
                            <button className="flex-1 px-4 py-3 text-gray-300 hover:bg-red-800">
                                Текущие
                            </button>
                        </div>

                        {/* Games List */}
                        <div className="flex-1 overflow-y-auto min-h-0">
                            {games.map((game) => (
                                <div key={game.id} className="border-b border-red-800 hover:bg-gray-800 transition-colors">
                                    <div className="p-4">
                                        <div className="flex items-center justify-between mb-2">
                                            <div className="flex items-center gap-2">
                                                <Crown className="w-4 h-4 text-yellow-500" />
                                                <span className="font-medium">{game.creator?.name || 'Unknown'}</span>
                                            </div>
                                            <Badge variant="outline" className="text-xs">
                                                {getGameTypeLabel(game.max_players)}
                                            </Badge>
                                        </div>

                                        <div className="text-sm text-gray-300 mb-2">
                                            {game.name}
                                        </div>

                                        <div className="flex justify-between items-center text-xs text-gray-400">
                                            <div className="flex gap-4">
                                                <span>{getGameSettings(game)[0]}</span>
                                                <span>{getGameSettings(game)[1]}</span>
                                                <span>{getGameSettings(game)[2]}</span>
                                                <span>{getGameSettings(game)[3]}</span>
                                            </div>
                                        </div>

                                        <div className="flex justify-between items-center mt-2">
                                            <div className="flex items-center gap-1 text-xs text-gray-400">
                                                <Users className="w-3 h-3" />
                                                <span>{game.current_players}/{game.max_players}</span>
                                            </div>
                                            <Button
                                                onClick={() => handleJoinGame(game.id)}
                                                size="sm"
                                                variant="outline"
                                                className="text-xs"
                                                disabled={game.current_players >= game.max_players}
                                            >
                                                {game.current_players >= game.max_players ? 'Заполнена' : 'Войти'}
                                            </Button>
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>

                        {/* Create Game Button */}
                        <div className="p-4 border-t border-red-800 flex-shrink-0">
                            <Button
                                onClick={() => setShowCreateForm(true)}
                                className="w-full bg-red-700 hover:bg-red-800 text-white"
                            >
                                Создать партию
                            </Button>
                        </div>
                    </div>

                    {/* Center Panel - Chat */}
                    <GameChat
                        messages={lobbyMessages}
                        players={onlineUsers}
                        onlineUsers={[]}
                        currentUserId={currentUserId}
                        onSendMessage={(message, isPrivate, replyTo) => {
                            // Используем очередь для отправки сообщений
                            return messageQueue.enqueue('/lobby/message', {
                                message,
                                is_private: isPrivate || false,
                                reply_to: replyTo || null
                            });
                        }}
                        placeholder="Введите сообщение"
                        highlightMentions={highlightMentions}
                        onUserDoubleClick={(user) => {
                            setChatSelectedUser(user);
                        }}
                        selectedUser={chatSelectedUser}
                    />

                    {/* Right Panel - Online Players */}
                    <div className="w-80 bg-gray-900 border-l border-red-800 flex flex-col">
                        <div className="p-4 border-b border-red-800 flex-shrink-0">
                            <div className="flex justify-between items-center mb-4">
                                <h3 className="font-medium">В зале</h3>
                                <div className="flex gap-2">
                                    <Button size="sm" variant="outline">Друзья</Button>
                                    <Button size="sm" variant="outline">Настройки</Button>
                                </div>
                            </div>
                        </div>

                        {/* Online Players List */}
                        <div className="flex-1 overflow-y-auto p-4 min-h-0">
                            {onlineUsers.map((user, index) => (
                                <div
                                    key={index}
                                    className="flex items-center gap-2 py-1 cursor-pointer hover:bg-gray-800 rounded px-2 transition-colors"
                                    onDoubleClick={() => {
                                        if (user.id !== currentUserId) {
                                            handleUserDoubleClick(user);
                                        }
                                    }}
                                    title={user.id !== currentUserId ? 'Двойной клик - написать личное сообщение' : ''}
                                >
                                    <div className="w-4 h-4 bg-yellow-500 rounded-sm flex items-center justify-center">
                                        <Crown className="w-2 h-2 text-black" />
                                    </div>
                                    <span className="text-sm">{user.name}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>

                {/* Create Game Modal */}
                {showCreateForm && (
                    <GameCreateForm onClose={() => setShowCreateForm(false)} />
                )}
            </div>
        </>
    );
}
