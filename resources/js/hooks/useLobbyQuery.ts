import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { router } from '@inertiajs/react';
import { Game, User } from '@/types';

/**
 * Ключи для кеша лобби
 */
export const lobbyKeys = {
    all: ['lobby'] as const,
    games: () => [...lobbyKeys.all, 'games'] as const,
    users: () => [...lobbyKeys.all, 'users'] as const,
    messages: () => [...lobbyKeys.all, 'messages'] as const,
    updates: () => [...lobbyKeys.all, 'updates'] as const,
};

interface LobbyData {
    games: Game[];
    onlineUsers: User[];
    lobbyMessages: any[];
}

/**
 * Вспомогательная функция для извлечения данных из Laravel Resources
 */
const extractData = <T,>(data: T[] | { data: T[] }): T[] => {
    if (Array.isArray(data)) return data;
    if (data && typeof data === 'object' && 'data' in data && Array.isArray(data.data)) return data.data;
    return [];
};

/**
 * Хук для получения данных лобби (игры, пользователи, сообщения)
 */
export function useLobby(initialData?: LobbyData) {
    return useQuery({
        queryKey: lobbyKeys.updates(),
        queryFn: async () => {
            const response = await fetch('/games/lobby-updates', {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });

            if (!response.ok) {
                throw new Error('Failed to fetch lobby data');
            }

            const data = await response.json();
            
            return {
                games: extractData(data.games),
                onlineUsers: extractData(data.onlineUsers),
                lobbyMessages: extractData(data.lobbyMessages),
            } as LobbyData;
        },
        initialData,
        staleTime: 3000, // 3 секунды
        refetchInterval: 3000, // Fallback polling каждые 3 секунды
    });
}

/**
 * Хук для присоединения к игре
 */
export function useJoinGame() {
    return useMutation({
        mutationFn: async (gameId: number) => {
            return new Promise<void>((resolve, reject) => {
                router.post(`/games/${gameId}/join`, {}, {
                    onSuccess: () => resolve(),
                    onError: (errors) => reject(errors),
                });
            });
        },
    });
}

/**
 * Хук для отправки сообщения в лобби
 */
export function useSendLobbyMessage() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async ({ message, isPrivate, replyTo }: { message: string; isPrivate?: boolean; replyTo?: number | null }) => {
            const response = await fetch('/lobby/message', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                },
                body: JSON.stringify({
                    message,
                    is_private: isPrivate || false,
                    reply_to: replyTo || null,
                }),
            });

            if (!response.ok) {
                throw new Error('Failed to send message');
            }

            return response.json();
        },
        onSuccess: () => {
            // Сообщения придут через WebSocket, но на всякий случай инвалидируем
            queryClient.invalidateQueries({ queryKey: lobbyKeys.messages() });
        },
    });
}
