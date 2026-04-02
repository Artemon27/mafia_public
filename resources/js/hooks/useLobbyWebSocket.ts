import { useEffect, useRef } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { lobbyKeys } from './useLobbyQuery';
import { Game, User } from '@/types';

interface UseLobbyWebSocketProps {
    currentUserId: number;
}

/**
 * Хук для управления WebSocket подключением к лобби
 * Автоматически обновляет кеш React Query при получении событий
 */
export function useLobbyWebSocket({ currentUserId }: UseLobbyWebSocketProps) {
    const queryClient = useQueryClient();
    const channelsRef = useRef<{
        lobby?: any;
        private?: any;
    }>({});

    useEffect(() => {
        if (!window.Echo) {
            console.warn('Echo (WebSocket) not available');
            return;
        }

        let websocketConnected = false;

        try {
            // ==========================================
            // Lobby channel (публичные события лобби)
            // ==========================================
            const lobbyChannel = window.Echo.channel('lobby');
            channelsRef.current.lobby = lobbyChannel;

            if (lobbyChannel) {
                console.log('Lobby WebSocket channel created');
                websocketConnected = true;

                // GameUpdated - обновление игры в лобби
                lobbyChannel.listen('GameUpdated', (e: { game: Game }) => {
                    console.log('Lobby WebSocket GameUpdated:', e);
                    
                    queryClient.setQueryData(lobbyKeys.updates(), (oldData: any) => {
                        if (!oldData) return oldData;

                        const existingGame = oldData.games.find((g: Game) => g.id === e.game.id);
                        let newGames;

                        if (existingGame) {
                            // Обновляем существующую игру
                            newGames = oldData.games.map((g: Game) => 
                                g.id === e.game.id ? e.game : g
                            );
                        } else if (e.game.status === 'waiting') {
                            // Добавляем новую игру если она в статусе waiting
                            newGames = [e.game, ...oldData.games];
                        } else {
                            newGames = oldData.games;
                        }

                        return {
                            ...oldData,
                            games: newGames,
                        };
                    });
                });

                // UserOnline - пользователь подключился
                lobbyChannel.listen('UserOnline', (e: { user: User }) => {
                    console.log('Lobby WebSocket UserOnline:', e);
                    
                    queryClient.setQueryData(lobbyKeys.updates(), (oldData: any) => {
                        if (!oldData) return oldData;

                        const userExists = oldData.onlineUsers.find((u: User) => u.id === e.user.id);
                        if (userExists) return oldData;

                        return {
                            ...oldData,
                            onlineUsers: [e.user, ...oldData.onlineUsers],
                        };
                    });
                });

                // UserOffline - пользователь отключился
                lobbyChannel.listen('UserOffline', (e: { user: User }) => {
                    console.log('Lobby WebSocket UserOffline:', e);
                    
                    queryClient.setQueryData(lobbyKeys.updates(), (oldData: any) => {
                        if (!oldData) return oldData;

                        return {
                            ...oldData,
                            onlineUsers: oldData.onlineUsers.filter((u: User) => u.id !== e.user.id),
                        };
                    });
                });

                // Lobby message sent
                lobbyChannel.listen('.lobby.message.sent', (e: any) => {
                    console.log('Lobby WebSocket lobby.message.sent:', e);
                    
                    if (e.message) {
                        queryClient.setQueryData(lobbyKeys.updates(), (oldData: any) => {
                            if (!oldData) return oldData;

                            const messageExists = oldData.lobbyMessages.some((msg: any) => msg.id === e.message.id);
                            if (messageExists) return oldData;

                            return {
                                ...oldData,
                                lobbyMessages: [...oldData.lobbyMessages, e.message],
                            };
                        });
                    }
                });
            }

            // ==========================================
            // Private messages channel
            // ==========================================
            try {
                const privateChannel = (window.Echo as any).private(`user.${currentUserId}.private`);
                channelsRef.current.private = privateChannel;

                if (privateChannel) {
                    console.log('Private channel created for user:', currentUserId);
                    websocketConnected = true;

                    privateChannel.listen('PrivateMessageSent', (e: any) => {
                        console.log('Private message received:', e);
                        
                        if (e.message) {
                            queryClient.setQueryData(lobbyKeys.updates(), (oldData: any) => {
                                if (!oldData) return oldData;

                                const messageExists = oldData.lobbyMessages.some((msg: any) => msg.id === e.message.id);
                                if (messageExists) return oldData;

                                return {
                                    ...oldData,
                                    lobbyMessages: [...oldData.lobbyMessages, e.message],
                                };
                            });
                        }
                    });
                }
            } catch (error) {
                console.log('Private channel not available in lobby:', error);
            }
        } catch (error) {
            console.error('Lobby WebSocket setup error:', error);
            websocketConnected = false;
        }

        // Cleanup function
        return () => {
            if (websocketConnected && window.Echo) {
                try {
                    const lobbyChannel = channelsRef.current.lobby;
                    if (lobbyChannel) {
                        lobbyChannel.stopListening('GameUpdated');
                        lobbyChannel.stopListening('UserOnline');
                        lobbyChannel.stopListening('UserOffline');
                        lobbyChannel.stopListening('.lobby.message.sent');
                    }

                    const privateChannel = channelsRef.current.private;
                    if (privateChannel) {
                        privateChannel.stopListening('PrivateMessageSent');
                    }
                } catch (error) {
                    console.error('Lobby WebSocket cleanup error:', error);
                }
            }
        };
    }, [currentUserId, queryClient]);

    return {
        isConnected: !!channelsRef.current.lobby,
    };
}
