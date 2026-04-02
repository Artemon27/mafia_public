import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { router } from '@inertiajs/react';
import { Game, GamePlayer } from '@/types';
import { Role } from '@/types/enums';

/**
 * Ключи для кеша React Query
 */
export const gameKeys = {
    all: ['games'] as const,
    lists: () => [...gameKeys.all, 'list'] as const,
    list: (filters: string) => [...gameKeys.lists(), { filters }] as const,
    details: () => [...gameKeys.all, 'detail'] as const,
    detail: (id: number) => [...gameKeys.details(), id] as const,
    updates: (id: number) => [...gameKeys.detail(id), 'updates'] as const,
};

/**
 * Хук для получения данных игры
 */
export function useGame(gameId: number, initialData?: Game) {
    return useQuery({
        queryKey: gameKeys.detail(gameId),
        queryFn: async () => {
            console.log('[useGame] Fetching game data from server...');
            const response = await fetch(`/games/${gameId}/updates`, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });

            if (!response.ok) {
                throw new Error('Failed to fetch game data');
            }

            const data = await response.json();
            console.log('[useGame] Fetched game data:', {
                revision: data.game.revision,
                phase: data.game.phase,
                status: data.game.status
            });
            return data.game as Game;
        },
        initialData,
        staleTime: 30000, // 30 секунд
        refetchInterval: 30000, // Fallback polling каждые 30 секунд
    });
}

/**
 * Хук для получения списка игр пользователя
 */
export function useUserGames() {
    return useQuery({
        queryKey: ['userGames'],
        queryFn: async () => {
            const response = await fetch('/games/user-games', {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });

            if (!response.ok) {
                throw new Error('Failed to fetch user games');
            }

            const data = await response.json();
            return data.games as Game[];
        },
        staleTime: 60000, // 1 минута
    });
}

/**
 * Хук для голосования
 */
export function useVote(gameId: number) {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async (targetId: number) => {
            return new Promise<void>((resolve, reject) => {
                router.post(
                    `/games/${gameId}/vote`,
                    { target_id: targetId },
                    {
                        onSuccess: () => resolve(),
                        onError: (errors) => reject(errors),
                    }
                );
            });
        },
        onSuccess: () => {
            // Инвалидируем кеш игры для обновления
            queryClient.invalidateQueries({ queryKey: gameKeys.detail(gameId) });
        },
    });
}

/**
 * Хук для ночного действия
 */
export function useNightAction(gameId: number) {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async (targetId: number) => {
            return new Promise<void>((resolve, reject) => {
                router.post(
                    `/games/${gameId}/night-action`,
                    { target_id: targetId },
                    {
                        onSuccess: () => resolve(),
                        onError: (errors: any) => reject(errors),
                    }
                );
            });
        },
        onSuccess: () => {
            queryClient.invalidateQueries({ queryKey: gameKeys.detail(gameId) });
        },
    });
}

/**
 * Хук для голосования за казнь/помилование
 */
export function useExecuteVote(gameId: number) {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async (execute: boolean) => {
            return new Promise<void>((resolve, reject) => {
                router.post(
                    `/games/${gameId}/execute-vote`,
                    { execute },
                    {
                        onSuccess: () => resolve(),
                        onError: (errors: any) => reject(errors),
                    }
                );
            });
        },
        onSuccess: () => {
            queryClient.invalidateQueries({ queryKey: gameKeys.detail(gameId) });
        },
    });
}

/**
 * Хук для выбора роли
 */
export function useSelectRole(gameId: number) {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async (cardIndex: number): Promise<{ success: boolean; role?: Role; message?: string }> => {
            return new Promise((resolve) => {
                router.post(
                    `/games/${gameId}/select-role`,
                    { card_index: cardIndex },
                    {
                        onSuccess: (page: any) => {
                            const updatedPlayer = page.props.currentPlayer as GamePlayer;
                            const selectedRole = updatedPlayer?.role;

                            if (selectedRole && selectedRole !== Role.UNASSIGNED) {
                                resolve({ success: true, role: selectedRole });
                            } else {
                                resolve({ success: false, message: 'Не удалось получить роль' });
                            }
                        },
                        onError: (errors) => {
                            const errorMessage = (errors as any).error || Object.values(errors)[0] || 'Ошибка при выборе карты';
                            resolve({ success: false, message: errorMessage as string });
                        },
                    }
                );
            });
        },
        onSuccess: () => {
            queryClient.invalidateQueries({ queryKey: gameKeys.detail(gameId) });
        },
    });
}

/**
 * Хук для отправки сообщения
 */
export function useSendMessage(gameId: number) {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async ({ message, isPrivate, replyTo }: { message: string; isPrivate?: boolean; replyTo?: number | null }) => {
            const response = await fetch(`/games/${gameId}/message`, {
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
            queryClient.invalidateQueries({ queryKey: gameKeys.detail(gameId) });
        },
    });
}
