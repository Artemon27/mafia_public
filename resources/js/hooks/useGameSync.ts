import { useEffect, useRef } from 'react';
import { Game } from '@/types';
import { GameStateManager } from '@/utils/gameStateManager';

interface UseGameSyncOptions {
    gameId: number;
    stateManager: GameStateManager;
    onSync: (game: Game) => void;
    interval?: number; // в миллисекундах, по умолчанию 30000 (30 секунд)
}

/**
 * Хук для периодической синхронизации состояния игры
 * Проверяет revision и при необходимости запрашивает полное состояние
 */
export function useGameSync({ gameId, stateManager, onSync, interval = 30000 }: UseGameSyncOptions) {
    const syncIntervalRef = useRef<NodeJS.Timeout | null>(null);
    const isSyncingRef = useRef(false);

    useEffect(() => {
        const performSync = async () => {
            // Если уже идёт синхронизация, пропускаем
            if (isSyncingRef.current) {
                console.log('Sync already in progress, skipping...');
                return;
            }

            // Проверяем, есть ли пропущенные ревизии
            if (!stateManager.hasMissedRevisions()) {
                console.log('No missed revisions, sync not needed');
                return;
            }

            console.log('Missed revisions detected, performing sync...', {
                currentRevision: stateManager.getCurrentRevision(),
                missedRevisions: stateManager.getMissedRevisions()
            });

            isSyncingRef.current = true;

            try {
                const response = await fetch(`/games/${gameId}/updates`, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                });

                if (response.ok) {
                    const data = await response.json();
                    
                    if (data.game) {
                        console.log('Full sync received, updating state...', {
                            serverRevision: data.game.revision,
                            clientRevision: stateManager.getCurrentRevision()
                        });

                        // Сбрасываем state manager и применяем новое состояние
                        stateManager.reset(data.game.revision || 0);
                        onSync(data.game);
                    }
                }
            } catch (error) {
                console.error('Sync error:', error);
            } finally {
                isSyncingRef.current = false;
            }
        };

        // Запускаем периодическую синхронизацию
        syncIntervalRef.current = setInterval(performSync, interval);

        // Выполняем первую проверку сразу (через небольшую задержку)
        const initialCheckTimeout = setTimeout(performSync, 5000);

        return () => {
            if (syncIntervalRef.current) {
                clearInterval(syncIntervalRef.current);
            }
            clearTimeout(initialCheckTimeout);
        };
    }, [gameId, stateManager, onSync, interval]);

    // Функция для принудительной синхронизации
    const forceSync = async () => {
        if (isSyncingRef.current) {
            console.log('Sync already in progress');
            return;
        }

        console.log('Force sync requested');
        isSyncingRef.current = true;

        try {
            const response = await fetch(`/games/${gameId}/updates`, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });

            if (response.ok) {
                const data = await response.json();
                
                if (data.game) {
                    console.log('Force sync completed', {
                        serverRevision: data.game.revision,
                        clientRevision: stateManager.getCurrentRevision()
                    });

                    stateManager.reset(data.game.revision || 0);
                    onSync(data.game);
                }
            }
        } catch (error) {
            console.error('Force sync error:', error);
        } finally {
            isSyncingRef.current = false;
        }
    };

    return { forceSync };
}
