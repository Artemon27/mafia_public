import { useEffect, useRef } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { gameKeys } from './useGameQuery';
import { 
    Game, 
    GamePlayer,
    PhaseChangedEvent, 
    EliminatePlayerEvent, 
    KomissarCheckEvent,
    GameRoleSelectionEvent,
    GameRoleSentEvent,
    GameMessageSentEvent,
    GameCountdownEvent,
    GameUpdatedEvent,
    GameStatusChangeEvent,
    VoteActionEvent,
    GameAction,
    GameNewPlayerJoinedEvent,
    GameNominatedPlayerEvent,
    GameNightActionEvent
} from '@/types';
import { 
    GameStateManager,
    updateGamePhase,
    updateGameStatus,
    eliminatePlayerInGame,
    updateGameSettings,
    addMessageToGame,
    updatePlayerInGame,
    addPlayerToGame,
    updateGameNominatedPlayer
} from '@/utils/gameStateManager';
import { ActionType, GamePhase, GameStatus } from '@/types/enums';

interface UseGameWebSocketProps {
    gameId: number;
    currentUserId: number;
    currentPlayerId: number;
    stateManager: GameStateManager;
    onPhaseTimeUpdate: (time: number) => void;
}

/**
 * Хук для управления WebSocket подключением к игре
 * Автоматически обновляет кеш React Query при получении событий
 */
export function useGameWebSocket({
    gameId,
    currentUserId,
    currentPlayerId,
    stateManager,
    onPhaseTimeUpdate,
}: UseGameWebSocketProps) {
    const queryClient = useQueryClient();
    const channelsRef = useRef<{
        user?: any;
        game?: any;
        private?: any;
    }>({});

    useEffect(() => {
        if (!(window as any).Echo) {
            console.warn('Echo (WebSocket) not available');
            return;
        }

        let websocketConnected = false;

        try {
            // ==========================================
            // User-specific channel (персональные события)
            // ==========================================
            const userChannel = (window as any).Echo.private(`user.${currentUserId}.game.${gameId}`);
            channelsRef.current.user = userChannel;

            if (userChannel) {
                console.log('WebSocket user channel created for game:', gameId, 'user:', currentUserId);
                websocketConnected = true;

                // PhaseChanged - смена фазы игры
                userChannel.listen('PhaseChanged', (e: PhaseChangedEvent) => {
                    console.log('[WS] PhaseChanged event received:', e);

                    stateManager.applyUpdate(e.revision, () => {
                        console.log('[WS] PhaseChanged: Updating React Query cache');
                        
                        // Обновляем кеш React Query
                        queryClient.setQueryData<Game>(gameKeys.detail(gameId), (oldGame: Game | undefined) => {
                            console.log('[WS] PhaseChanged: oldGame =', oldGame?.phase, 'rev =', oldGame?.revision);
                            console.log('[WS] PhaseChanged: newPhase =', e.newPhase, 'newRev =', e.revision);
                            if (!oldGame) return oldGame;
                            
                            const updatedGame = updateGamePhase(
                                oldGame,
                                e.newPhase,
                                e.dayNumber,
                                e.phaseStartedAt,
                                e.timeLimit,
                                e.revision
                            );
                            
                            console.log('[WS] PhaseChanged: updatedGame phase =', updatedGame.phase, 'rev =', updatedGame.revision);
                            console.log('[WS] PhaseChanged: Object reference changed?', oldGame !== updatedGame);
                            return updatedGame;
                        });

                        // Обновляем таймер
                        onPhaseTimeUpdate(e.timeLimit);
                        console.log('[WS] PhaseChanged: Update completed');
                    });
                });

                // GameUpdated - полное обновление игры (при старте или завершении)
                userChannel.listen('GameUpdated', (e: GameUpdatedEvent) => {
                    console.log('[WS] GameUpdated event received:', e);

                    if (e.game) {
                        console.log('[WS] GameUpdated: Applying full game state, status =', e.game.status, 'revision =', e.game.revision);
                        
                        // Применяем полное состояние игры
                        stateManager.applyUpdate(e.game.revision || 0, () => {
                            queryClient.setQueryData<Game>(gameKeys.detail(gameId), e.game);
                            // currentPlayer автоматически обновится через useMemo в Show.tsx
                            console.log('[WS] GameUpdated: Update completed');
                        });

                        // Сбрасываем state manager при завершении
                        if (e.game.status === 'finished') {
                            stateManager.reset(e.game.revision || 0);
                        }
                    }
                });

                // GameRoleSent - получена роль игроком
                userChannel.listen('.game.role.sent', (e: GameRoleSentEvent) => {
                    console.log('GameRoleSent event:', e);

                    stateManager.applyUpdate(e.revision, () => {
                        // Обновляем в кеше React Query
                        queryClient.setQueryData<Game>(gameKeys.detail(gameId), (oldGame: Game | undefined) => {
                            if (!oldGame) return oldGame;
                            return updatePlayerInGame(oldGame, e.player_id, {
                                role: e.player_role,
                            });
                        });
                        // currentPlayer автоматически обновится через useMemo + useOptimistic в Show.tsx
                        console.log('[WS] GameRoleSent: Role updated in cache, currentPlayer will sync automatically');
                    });
                });

                // KomissarCheck - результат проверки комиссаром
                userChannel.listen('.game.komissar.check', (e: KomissarCheckEvent) => {
                    console.log('KomissarCheck event:', e);

                    stateManager.applyUpdate(e.revision, () => {
                        queryClient.setQueryData<Game>(gameKeys.detail(gameId), (oldGame: Game | undefined) => {
                            if (!oldGame) return oldGame;
                            return updatePlayerInGame(oldGame, e.target_id, {
                                role: e.target_role,
                                is_checked: true,
                            });
                        });
                    });
                });

                // GameNightAction - действие ночью
                userChannel.listen('.game.night.action', (e: GameNightActionEvent) => {
                    console.log('[WS] GameNightAction event received:', e);

                    stateManager.applyUpdate(e.revision, () => {
                        queryClient.setQueryData<Game>(gameKeys.detail(gameId), (oldGame: Game | undefined) => {
                            if (!oldGame) return oldGame;
                                
                            const newAction: GameAction = {
                                id: e.id,
                                game_id: oldGame.id,
                                player_id: e.player_id,
                                target_id: e.target_id,
                                action_type: e.action_type,
                                phase: e.phase,
                                round: e.round,
                                player: (() => {
                                    const p = oldGame.players.find(p => p.id === e.player_id);
                                    return p ? { id: p.id, user: { id: p.user.id, name: p.user.name } } : undefined;
                                })(),
                            };

                            return {
                                ...oldGame,
                                actions: [...(oldGame.actions || []), newAction]
                            };
                        });
                    });
                });
            }

            // ==========================================
            // Game-wide channel (события для всех игроков)
            // ==========================================
            const gameChannel = (window as any).Echo.private(`game.${gameId}`);
            channelsRef.current.game = gameChannel;

            if (gameChannel) {
                console.log('Game private WebSocket channel created for game:', gameId);
                websocketConnected = true;

                // EliminatePlayer - игрок исключен
                gameChannel.listen('.game.eliminate.player', (e: EliminatePlayerEvent) => {
                    console.log('[WS] EliminatePlayer event received:', e);

                    stateManager.applyUpdate(e.revision, () => {
                        console.log('[WS] EliminatePlayer: Updating React Query cache');
                        
                        queryClient.setQueryData<Game>(gameKeys.detail(gameId), (oldGame: Game | undefined) => {
                            if (!oldGame) return oldGame;
                            
                            const updatedGame = eliminatePlayerInGame(oldGame, e.player_id, e.player_role, e.revision);
                            const player = updatedGame.players.find(p => p.id === e.player_id);
                            console.log('[WS] EliminatePlayer: player', e.player_id, 'is_alive =', player?.is_alive);
                            console.log('[WS] EliminatePlayer: Object reference changed?', oldGame !== updatedGame);
                            
                            return updatedGame;
                        });

                        // currentPlayer автоматически обновится через useMemo в Show.tsx
                        if (e.player_id === currentPlayerId) {
                            console.log('[WS] EliminatePlayer: Current player eliminated, will sync automatically');
                        }
                        
                        console.log('[WS] EliminatePlayer: Update completed');
                    });
                });

                // GameRoleSelection - обновление выбранных карт
                gameChannel.listen('.game.role.selection', (e: GameRoleSelectionEvent) => {
                    console.log('GameRoleSelection event:', e);

                    stateManager.applyUpdate(e.revision, () => {
                        queryClient.setQueryData<Game>(gameKeys.detail(gameId), (oldGame: Game | undefined) => {
                            if (!oldGame) return oldGame;
                            return updateGameSettings(oldGame, {
                                taken_cards: e.taken_cards,
                            }, e.revision);
                        });
                    });
                });

                // VoteActionEvent - результат голосования
                gameChannel.listen('.game.vote.action', (e: VoteActionEvent) => {
                    console.log('[WS] VoteActionEvent event:', e);

                    stateManager.applyUpdate(e.revision, () => {
                        console.log('[WS] VoteActionEvent: User', e.player_id, 'voted for player', e.target_id);
                        
                        queryClient.setQueryData<Game>(gameKeys.detail(gameId), (oldGame: Game | undefined) => {
                            if (!oldGame) return oldGame;

                            const newAction: GameAction = {
                                id: e.id,
                                game_id: oldGame.id,
                                player_id: e.player_id,
                                target_id: e.target_id,
                                action_type: ActionType.VOTE,
                                phase: e.phase,
                                round: e.round,
                                player: (() => {
                                    const p = oldGame.players.find(p => p.id === e.player_id);
                                    return p ? { id: p.id, user: { id: p.user.id, name: p.user.name } } : undefined;
                                })(),
                            };
                            // Находим игрока по user_id

                            return {
                                ...oldGame,
                                actions: [...(oldGame.actions || []), newAction],
                                revision: e.revision
                            };
                        });
                    });
                });

                // GameMessageSent - новое сообщение
                gameChannel.listen('.game.message.sent', (e: GameMessageSentEvent) => {
                    console.log('[WS] GameMessageSent event received:', e);

                    stateManager.applyUpdate(e.revision, () => {
                        console.log('[WS] GameMessageSent: Updating React Query cache');
                        
                        queryClient.setQueryData<Game>(gameKeys.detail(gameId), (oldGame: Game | undefined) => {
                            if (!oldGame) return oldGame;
                            
                            const updatedGame = addMessageToGame(oldGame, e.message);
                            console.log('[WS] GameMessageSent: messages count =', updatedGame.messages?.length);
                            console.log('[WS] GameMessageSent: Object reference changed?', oldGame !== updatedGame);
                            
                            return updatedGame;
                        });
                        
                        console.log('[WS] GameMessageSent: Update completed');
                    });
                });

                // GameCountdown - обратный отсчет
                gameChannel.listen('.game.countdown', (e: GameCountdownEvent) => {
                    console.log('GameCountdown event:', e);
                    stateManager.applyUpdate(e.revision, () => {
                        onPhaseTimeUpdate(e.seconds_remaining);
                    });
                });

                // PhaseChanged - смена фазы игры
                gameChannel.listen('.game.status.change', (e: GameStatusChangeEvent) => {
                    console.log('[WS] Status change event received:', e);

                    stateManager.applyUpdate(e.revision, () => {                        
                        queryClient.setQueryData<Game>(gameKeys.detail(gameId), (oldGame: Game | undefined) => {
                            if (!oldGame) return oldGame;
                            return updateGameStatus(oldGame, e.status as GameStatus);
                        });
                    });
                });

                // PlayerJoined - новый игрок присоединился к игре
                gameChannel.listen('.game.new.player.joined', (e: GameNewPlayerJoinedEvent) => {
                    console.log('[WS] PlayerJoined event received:', e);

                    stateManager.applyUpdate(e.revision, () => {
                        queryClient.setQueryData<Game>(gameKeys.detail(gameId), (oldGame: Game | undefined) => {
                            if (!oldGame) return oldGame;
                            console.log('[WS] PlayerJoined: positionsTable:', e.positions_table);
                            return addPlayerToGame(oldGame, e.player, e.positions_table);
                        });
                    });
                });

                // GameNominatedPlayer - игрок номинирован на казнь
                gameChannel.listen('.game.nominated.player', (e: GameNominatedPlayerEvent) => {
                    console.log('[WS] NominatedPlayer event received:', e);

                    stateManager.applyUpdate(e.revision, () => {
                        queryClient.setQueryData<Game>(gameKeys.detail(gameId), (oldGame: Game | undefined) => {
                            if (!oldGame) return oldGame;
                            return updateGameNominatedPlayer(oldGame, e.nominated_player_id);
                        });
                    });
                });
            }

            // ==========================================
            // Private messages channel
            // ==========================================
            try {
                const privateMessagesChannel = (window as any).Echo.private(`user.${currentUserId}.private`);
                channelsRef.current.private = privateMessagesChannel;

                if (privateMessagesChannel) {
                    console.log('Private messages channel created for user:', currentUserId);
                    websocketConnected = true;

                    privateMessagesChannel.listen('PrivateMessageSent', (e: any) => {
                        if (e.message) {
                            queryClient.setQueryData<Game>(gameKeys.detail(gameId), (oldGame: Game | undefined) => {
                                if (!oldGame) return oldGame;
                                return addMessageToGame(oldGame, e.message);
                            });
                        }
                    });
                }
            } catch (error) {
                console.log('Private messages channel not available:', error);
            }
        } catch (error) {
            console.error('WebSocket setup error:', error);
            websocketConnected = false;
        }

        // Cleanup function
        return () => {
            if (websocketConnected && (window as any).Echo) {
                try {
                    const userChannel = channelsRef.current.user;
                    if (userChannel) {
                        userChannel.stopListening('GameUpdated');
                        userChannel.stopListening('PhaseChanged');
                        userChannel.stopListening('.game.role.sent');
                        userChannel.stopListening('.game.komissar.check');
                        userChannel.stopListening('.game.night.action');
                    }

                    const gameChannel = channelsRef.current.game;
                    if (gameChannel) {
                        gameChannel.stopListening('.game.eliminate.player');
                        gameChannel.stopListening('.game.role.selection');
                        gameChannel.stopListening('.game.message.sent');
                        gameChannel.stopListening('.game.countdown');
                        gameChannel.stopListening('.game.vote.action');
                        gameChannel.stopListening('.game.status.change');
                        gameChannel.stopListening('.game.new.player.joined');
                        gameChannel.stopListening('.game.nominated.player');
                    }

                    const privateChannel = channelsRef.current.private;
                    if (privateChannel) {
                        privateChannel.stopListening('PrivateMessageSent');
                    }
                } catch (error) {
                    console.error('WebSocket cleanup error:', error);
                }
            }
        };
    }, [gameId, currentUserId, currentPlayerId, stateManager, queryClient, onPhaseTimeUpdate]);

    return {
        isConnected: !!channelsRef.current.user,
    };
}
