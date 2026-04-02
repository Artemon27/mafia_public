import { useState, useEffect, useRef, useMemo, useOptimistic } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Game, GamePlayer, SharedData } from '@/types';
import { Role } from '@/types/enums';
import { GameHeader } from '@/components/game-header';
import { GameChat } from '@/components/game-chat';
import { RoleCardSelection } from '@/components/role-card-selection';
import { GameStateManager } from '@/utils/gameStateManager';
import { messageQueue } from '@/utils/messageQueue';
import { useGame, useUserGames, useVote, useNightAction, useExecuteVote, useSelectRole } from '@/hooks/useGameQuery';
import { useGameWebSocket } from '@/hooks/useGameWebSocket';
import { useGameSync } from '@/hooks/useGameSync';
import { useGameActions } from './hooks/useGameActions';
import { GameRoleCard } from './components/GameRoleCard';
import { GamePlayersList } from './components/GamePlayersList';
import { GameVotingPanel } from './components/GameVotingPanel';

interface GameResource {
    data: Game;
}

interface Props {
    game: GameResource;
    currentPlayer: GamePlayer;
    canStart: boolean;
}

export default function GameShow({ game: initialGameResource, currentPlayer: initialCurrentPlayer, canStart }: Props) {
    const { props } = usePage<SharedData>();
    const currentUserId = props.auth.user.id;

    // ========================================
    // React Query hooks
    // ========================================
    const { data: game, isLoading } = useGame(initialGameResource.data.id, initialGameResource.data);
    const { data: userGames = [] } = useUserGames();
    
    // Логируем обновления game
    useEffect(() => {
        if (game) {
            console.log('[Game] React Query data updated:', {
                revision: game.revision,
                phase: game.phase,
                status: game.status,
                playersCount: game.players?.length,
                messagesCount: game.messages?.length
            });
        }
    }, [game]);
    const voteMutation = useVote(initialGameResource.data.id);
    const nightActionMutation = useNightAction(initialGameResource.data.id);
    const executeVoteMutation = useExecuteVote(initialGameResource.data.id);
    const selectRoleMutation = useSelectRole(initialGameResource.data.id);

    // ========================================
    // Local state
    // ========================================
    const [phaseTimeLeft, setPhaseTimeLeft] = useState<number>(30);
    const [chatSelectedUser, setChatSelectedUser] = useState<{id: number, name: string} | null>(null);
    const [showRoleSelection, setShowRoleSelection] = useState(false);

    // ========================================
    // Current Player - Single Source of Truth from React Query
    // ========================================
    // Вычисляем реального игрока из game.players (источник истины)
    const realCurrentPlayer = useMemo(() => 
        game?.players.find(p => p.id === initialCurrentPlayer.id) || initialCurrentPlayer,
        [game?.players, initialCurrentPlayer.id]
    );

    // React 19 useOptimistic для оптимистичных обновлений UI
    const [currentPlayer, addOptimisticUpdate] = useOptimistic(
        realCurrentPlayer,
        (state, optimisticValue: Partial<GamePlayer>) => ({
            ...state,
            ...optimisticValue
        })
    );

    // ========================================
    // Game Actions Hook (вся логика действий)
    // ========================================
    const {
        selectedTarget,
        setSelectedTarget,
        setLocalVotedInEvening,
        setLocalVotedInDay,
        setLocalActedInNight,
        hasVotedInEvening,
        hasVotedInDay,
        hasActedInNight,
        canPlayerAct,
        canSeePlayerRole,
        getVoteCount,
        getVoters,
    } = useGameActions(game, currentPlayer);

    // ========================================
    // GameStateManager для управления ревизиями
    // ========================================
    const stateManagerRef = useRef<GameStateManager | null>(null);
    if (!stateManagerRef.current) {
        const initialRevision = initialGameResource.data.revision || 0;
        console.log('[Game] Initializing GameStateManager with revision:', initialRevision);
        stateManagerRef.current = new GameStateManager(initialRevision);
    }

    // ========================================
    // WebSocket integration
    // ========================================
    useGameWebSocket({
        gameId: initialGameResource.data.id,
        currentUserId,
        currentPlayerId: initialCurrentPlayer.id,
        stateManager: stateManagerRef.current,
        onPhaseTimeUpdate: setPhaseTimeLeft,
    });

    // ========================================
    // Синхронизация состояния
    // ========================================
    useGameSync({
        gameId: initialGameResource.data.id,
        stateManager: stateManagerRef.current,
        onSync: (syncedGame: Game) => {
            console.log('Game state synced from server');
            // currentPlayer автоматически обновится через realCurrentPlayer + useOptimistic
        },
        interval: 30000,
    });

    // ========================================
    // Таймер фазы
    // ========================================
    useEffect(() => {
        if (!game || game.status !== 'in_progress' || !game.phase_started_at) {
            setPhaseTimeLeft(0);
            return;
        }

        const updateTimer = () => {
            if (!game.phase_started_at) {
                setPhaseTimeLeft(0);
                return;
            }

            const phaseStartTime = new Date(game.phase_started_at).getTime();
            const phaseDuration = game.phase_time_limit ? game.phase_time_limit * 1000 : 30 * 1000;
            const now = Date.now();
            const elapsed = now - phaseStartTime;
            const remaining = Math.max(0, phaseDuration - elapsed);
            const remainingSeconds = Math.ceil(remaining / 1000);

            setPhaseTimeLeft(remainingSeconds);
        };

        updateTimer();
        const timer = setInterval(updateTimer, 1000);
        return () => clearInterval(timer);
    }, [game?.phase_started_at, game?.phase, game?.status, game?.phase_time_limit]);

    // ========================================
    // Управление отображением overlay выбора роли
    // ========================================
    useEffect(() => {
        if (!game) return;
        
        if (game.phase === 'role_selection' && game.status === 'in_progress') {
            setShowRoleSelection(true);
        } else {
            setShowRoleSelection(false);
        }
    }, [game?.phase, game?.status]);

    // ========================================
    // Сброс локальных флагов при смене фазы
    // ========================================
    useEffect(() => {
        if (!game) return;
        
        setLocalVotedInDay(false);
        setLocalVotedInEvening(false);
        setLocalActedInNight(false);
        setSelectedTarget(null);
    }, [game?.phase]);

    // ========================================
    // Обработчики действий
    // ========================================
    
    const handleVote = async () => {
        if (!selectedTarget) return;

        // Оптимистичное обновление UI через React 19 useOptimistic
        addOptimisticUpdate({
            is_voted: true,
            voted_for_id: selectedTarget
        });

        try {
            await voteMutation.mutateAsync(selectedTarget);
            // Когда game.players обновится через WebSocket,
            // realCurrentPlayer автоматически обновится,
            // и useOptimistic синхронизируется с реальным состоянием
            setLocalVotedInDay(true);
            setSelectedTarget(null);
        } catch (error) {
            // useOptimistic автоматически откатится к realCurrentPlayer при ошибке
            console.error('Vote error:', error);
        }
    };

    const handleNightAction = async () => {
        if (!selectedTarget) return;

        try {
            await nightActionMutation.mutateAsync(selectedTarget);
            setLocalActedInNight(true);
            setSelectedTarget(null);
        } catch (error) {
            console.error('Night action error:', error);
        }
    };

    const handleExecuteVote = async (executeVote: boolean) => {
        try {
            await executeVoteMutation.mutateAsync(executeVote);
            setLocalVotedInEvening(true);
        } catch (error) {
            console.error('Execute vote error:', error);
        }
    };

    const handleStartGame = () => {
        if (!game) return;
        router.post(`/games/${game.id}/start`);
    };

    const handleAddBot = () => {
        if (!game) return;
        router.post(`/games/${game.id}/add-bot`, {}, {
            onError: (errors) => {
                console.error('Error adding bot:', errors);
            },
        });
    };

    const highlightMentions = (text: string) => {
        if (!game) return text;
        const playerNames = (game.players || []).map(p => p.user.name);
        let highlightedText = text;

        playerNames.forEach(name => {
            const regex = new RegExp(`\\b${name}\\b`, 'gi');
            highlightedText = highlightedText.replace(regex, `<span class="bg-red-800 text-red-200 px-1 rounded">${name}</span>`);
        });

        return highlightedText;
    };

    const handleGoToLobby = () => {
        router.visit('/games');
    };

    const handleGameChange = (gameId: string) => {
        if (!game) return;
        const selectedGame = userGames.find(g => g.id.toString() === gameId);
        if (selectedGame && selectedGame.id !== game.id) {
            router.visit(`/games/${selectedGame.id}`);
        }
    };

    const handlePlayerDoubleClick = (player: GamePlayer) => {
        if (player.user_id === currentUserId) return;

        const chatUser = {
            id: player.user_id,
            name: player.user.name
        };

        setChatSelectedUser(chatUser);
        console.log('Выбран пользователь для личного сообщения:', chatUser.name);
    };

    const handleCardSelect = async (cardIndex: number): Promise<{ success: boolean; role?: Role; message?: string }> => {
        if (!game || game.phase !== 'role_selection') {
            return { success: false, message: 'Не фаза выбора ролей' };
        }

        try {
            const result = await selectRoleMutation.mutateAsync(cardIndex);
            
            if (result.success && result.role) {
                // Оптимистичное обновление через React 19 useOptimistic
                addOptimisticUpdate({
                    role: result.role,
                });
            }
            
            return {
                success: result.success,
                role: result.role || undefined,
                message: result.message
            };
        } catch (error) {
            console.error('Error selecting role:', error);
            return { success: false, message: 'Ошибка при выборе карты' };
        }
    };

    // ========================================
    // Loading state
    // ========================================
    if (isLoading || !game) {
        return (
            <div className="min-h-screen bg-gradient-to-br from-black via-gray-900 to-red-950 text-white flex items-center justify-center">
                <div className="text-center">
                    <div className="animate-spin rounded-full h-12 w-12 border-b-2 border-white mx-auto mb-4"></div>
                    <p className="text-gray-300">Загрузка игры...</p>
                </div>
            </div>
        );
    }

    const isVoting = voteMutation.isPending || nightActionMutation.isPending || executeVoteMutation.isPending;

    // ========================================
    // Render
    // ========================================
    return (
        <>
            <Head title={`Игра: ${game.name}`} />

            <div className="min-h-screen bg-gradient-to-br from-black via-gray-900 to-red-950 text-white">
                {/* Header */}
                <GameHeader
                    currentTab="game"
                    currentGame={game}
                    userGames={userGames}
                    onGameChange={handleGameChange}
                    onGoToLobby={handleGoToLobby}
                />

                <div className="flex h-[calc(100vh-60px)]">
                    {/* Left Panel - Role Card */}
                    <GameRoleCard
                        currentPlayer={currentPlayer}
                        game={game}
                        phaseTimeLeft={phaseTimeLeft}
                        canStart={canStart}
                        isVoting={isVoting}
                        onStartGame={handleStartGame}
                        onAddBot={handleAddBot}
                        onShowRoleSelection={() => setShowRoleSelection(true)}
                        canPlayerAct={canPlayerAct()}
                    />

                    {/* Center Panel - Chat */}
                    <GameChat
                        messages={game.messages || []}
                        players={game.players?.filter(p => p.is_alive).map(p => ({ id: p.user_id, name: p.user.name })) || []}
                        onlineUsers={game.players?.map(p => ({ id: p.user_id, name: p.user.name })) || []}
                        currentUserId={currentUserId}
                        onSendMessage={(message, isPrivate, replyTo) => {
                            return messageQueue.enqueue(`/games/${game.id}/message`, {
                                message,
                                is_private: isPrivate || false,
                                reply_to: replyTo || null
                            });
                        }}
                        disabled={!currentPlayer.is_alive}
                        placeholder="Введите сообщение"
                        highlightMentions={highlightMentions}
                        onUserDoubleClick={(user) => {
                            setChatSelectedUser(user);
                        }}
                        selectedUser={chatSelectedUser}
                    >
                        {/* Evening Voting Panel */}
                        <GameVotingPanel
                            game={game}
                            currentPlayer={currentPlayer}
                            hasVotedInEvening={hasVotedInEvening()}
                            isVoting={isVoting}
                            onExecuteVote={handleExecuteVote}
                        />
                    </GameChat>

                    {/* Right Panel - Players List */}
                    <GamePlayersList
                        game={game}
                        currentPlayer={currentPlayer}
                        currentUserId={currentUserId}
                        selectedTarget={selectedTarget}
                        onSelectTarget={setSelectedTarget}
                        onPlayerDoubleClick={handlePlayerDoubleClick}
                        canPlayerAct={canPlayerAct()}
                        hasVotedInDay={hasVotedInDay()}
                        hasActedInNight={hasActedInNight()}
                        isVoting={isVoting}
                        getVoteCount={getVoteCount}
                        getVoters={getVoters}
                        canSeePlayerRole={canSeePlayerRole}
                        onVote={handleVote}
                        onNightAction={handleNightAction}
                    />
                </div>
            </div>

            {/* Role Selection Overlay */}
            {showRoleSelection && (
                <div
                    className="fixed inset-0 bg-black bg-opacity-75 flex items-center justify-center z-50 animate-fade-in"
                    onClick={() => setShowRoleSelection(false)}
                >
                    <div
                        className="bg-gray-900 rounded-lg max-w-6xl max-h-[95vh] overflow-y-auto border border-red-800 m-4 w-full animate-scale-in"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <div className="flex justify-between items-center p-4 border-b border-red-800">
                            <h2 className="text-xl font-bold text-white">Выберите роль</h2>
                            <button
                                onClick={() => setShowRoleSelection(false)}
                                className="text-gray-400 hover:text-white text-2xl font-bold w-8 h-8 flex items-center justify-center rounded-full hover:bg-gray-800 transition-colors"
                                title="Закрыть"
                            >
                                ×
                            </button>
                        </div>

                        <RoleCardSelection
                            availableRolesCount={
                                game.settings?.available_roles_count ||
                                (game.phase === 'role_selection' ? game.current_players : 0)
                            }
                            takenCards={game.settings?.taken_cards || []}
                            currentUserId={currentUserId}
                            timeLeft={phaseTimeLeft}
                            onCardSelect={handleCardSelect}
                            playerTotal={game.total_players}
                            isSelectionOver={phaseTimeLeft <= 0}
                            currentPlayerRole={currentPlayer.role || Role.UNASSIGNED}
                            myCardIndex={game.settings?.selected_role || null}
                            onClose={() => setShowRoleSelection(false)}
                        />
                    </div>
                </div>
            )}
        </>
    );
}
