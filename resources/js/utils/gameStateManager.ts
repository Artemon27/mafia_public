import { Game, GamePlayer } from '@/types';
import { GamePhase, GameStatus, Role } from '@/types/enums';

/**
 * GameStateManager - управляет состоянием игры с поддержкой revision
 */
export class GameStateManager {
    private currentRevision: number = 0;
    private pendingUpdates: Map<number, () => void> = new Map();
    private missedRevisions: Set<number> = new Set();

    constructor(initialRevision: number = 0) {
        this.currentRevision = initialRevision;
    }

    /**
     * Получить текущую ревизию
     */
    getCurrentRevision(): number {
        return this.currentRevision;
    }

    /**
     * Проверить, нужно ли применить обновление с данной ревизией
     */
    shouldApplyUpdate(incomingRevision: number): boolean {
        // Если ревизия слишком старая - пропускаем
        if (incomingRevision < this.currentRevision) {
            console.warn(`Ignoring old revision: ${incomingRevision}, current: ${this.currentRevision}`);
            return false;
        }

        // Если ревизия равна текущей - применяем (несколько событий с одной ревизией)
        if (incomingRevision === this.currentRevision) {
            return true;
        }

        // Если ревизия следующая - применяем
        if (incomingRevision === this.currentRevision + 1) {
            return true;
        }

        // Если ревизия пропущена - сохраняем в pending
        if (incomingRevision > this.currentRevision + 1) {
            console.warn(`Missing revisions detected. Current: ${this.currentRevision}, incoming: ${incomingRevision}`);
            this.missedRevisions.add(incomingRevision);
            return false;
        }

        return true;
    }

    /**
     * Применить обновление и обновить ревизию
     */
    applyUpdate(newRevision: number, updateFn: () => void): void {
        console.log(`[StateManager] applyUpdate called: incoming=${newRevision}, current=${this.currentRevision}`);
        
        if (this.shouldApplyUpdate(newRevision)) {
            console.log(`[StateManager] Applying update for revision ${newRevision}`);
            updateFn();
            
            // Обновляем текущую ревизию только если новая больше
            if (newRevision > this.currentRevision) {
                console.log(`[StateManager] Updating current revision from ${this.currentRevision} to ${newRevision}`);
                this.currentRevision = newRevision;
            }

            // Проверяем, есть ли pending обновления для следующих ревизий
            this.processPendingUpdates();
        } else if (newRevision > this.currentRevision) {
            console.log(`[StateManager] Saving update for revision ${newRevision} as pending`);
            // Сохраняем обновление для последующего применения
            this.pendingUpdates.set(newRevision, updateFn);
        } else {
            console.log(`[StateManager] Skipping update for revision ${newRevision} (too old or duplicate)`);
        }
    }

    /**
     * Обработать pending обновления
     */
    private processPendingUpdates(): void {
        let nextRevision = this.currentRevision + 1;
        
        while (this.pendingUpdates.has(nextRevision)) {
            const updateFn = this.pendingUpdates.get(nextRevision);
            if (updateFn) {
                updateFn();
                this.currentRevision = nextRevision;
                this.pendingUpdates.delete(nextRevision);
                this.missedRevisions.delete(nextRevision);
            }
            nextRevision++;
        }
    }

    /**
     * Проверить, есть ли пропущенные ревизии
     */
    hasMissedRevisions(): boolean {
        return this.missedRevisions.size > 0 || this.pendingUpdates.size > 0;
    }

    /**
     * Получить список пропущенных ревизий
     */
    getMissedRevisions(): number[] {
        return Array.from(this.missedRevisions).sort((a, b) => a - b);
    }

    /**
     * Сбросить состояние (после полной синхронизации)
     */
    reset(newRevision: number): void {
        this.currentRevision = newRevision;
        this.pendingUpdates.clear();
        this.missedRevisions.clear();
    }

    /**
     * Очистить старые pending обновления
     */
    clearOldPendingUpdates(): void {
        const maxAge = 10; // Максимальная разница в ревизиях
        
        for (const [revision, _] of this.pendingUpdates) {
            if (revision < this.currentRevision - maxAge) {
                this.pendingUpdates.delete(revision);
                this.missedRevisions.delete(revision);
            }
        }
    }
}

/**
 * Вспомогательные функции для обновления состояния игры
 */

/**
 * Обновить игрока в списке игроков
 */
export function updatePlayerInGame(
    game: Game,
    playerId: number,
    updates: Partial<GamePlayer>
): Game {
    const updatedGame = {
        ...game,
        players: game.players.map(p =>
            p.id === playerId ? { ...p, ...updates } : p
        )
    };
    
    return updatedGame;
}

/**
 * Пометить игрока как мертвого
 */
export function eliminatePlayerInGame(
    game: Game,
    playerId: number,
    role: Role,
    revision?: number
): Game {
    const updatedGame = {
        ...game,
        players: game.players.map(p =>
            p.id === playerId
                ? { ...p, is_alive: false, role: role }
                : p
        )
    };
    
    if (revision !== undefined) {
        updatedGame.revision = revision;
    }
    
    return updatedGame;
}

/**
 * Обновить фазу игры
 */
export function updateGamePhase(
    game: Game,
    newPhase: GamePhase,
    dayNumber: number,
    phaseStartedAt: string,
    timeLimit: number,
    revision?: number
): Game {
    const updatedGame = {
        ...game,
        phase: newPhase,
        day_number: dayNumber,
        phase_started_at: phaseStartedAt,
        phase_time_limit: timeLimit,
        // Сбрасываем флаги голосования у всех игроков при смене фазы
        players: game.players.map(player => ({
            ...player,
            is_voted: false,
            voted_for_id: undefined
        }))
    };
    
    // Обновляем revision если передан
    if (revision !== undefined) {
        updatedGame.revision = revision;
    }
    
    return updatedGame;
}

/**
 * Обновить статус игры
 */
export function updateGameStatus(
    game: Game,
    newStatus: GameStatus,
): Game {
    const updatedGame = {
        ...game,
        status: newStatus,
    };
    
    return updatedGame;
}

export function updateGameNominatedPlayer(
    game: Game,
    nominatedPlayerId: number,
): Game {
    return {
        ...game,
        nominated_player_id: nominatedPlayerId,
    };
}
/**
 * Обновить настройки игры (taken_cards для выбора ролей)
 */
export function updateGameSettings(
    game: Game,
    settingsUpdate: Partial<Game['settings']>,
    revision?: number
): Game {
    const updatedGame = {
        ...game,
        settings: {
            ...game.settings,
            ...settingsUpdate
        }
    };
    
    if (revision !== undefined) {
        updatedGame.revision = revision;
    }
    
    return updatedGame;
}

/**
 * Добавить сообщение в игру
 */
export function addMessageToGame(game: Game, message: any): Game {
    const messages = game.messages || [];
    
    // Проверяем, нет ли уже такого сообщения
    const messageExists = messages.some(m => m.id === message.id);
    if (messageExists) {
        console.log('[gameStateManager] Message already exists, skipping:', message.id);
        return game;
    }

    console.log('[gameStateManager] Adding message:', message.id);
    const updatedGame = {
        ...game,
        messages: [...messages, message]
    };

    return updatedGame;
}

/**
 * Добавить игрока в игру
 */
export function addPlayerToGame(game: Game, player: GamePlayer, positionsTable: Array<number>): Game {
    const playerExists = game.players.some(p => p.id === player.id);
    
    const updatedPlayers = playerExists 
        ? game.players 
        : [...game.players, player];
        console.log('[addPlayerToGame] Player exists?', playerExists);

    // Сортируем игроков в порядке, соответствующем positionsTable
    const sortedPlayers = positionsTable
        .map(id => updatedPlayers.find(p => p.id === id))
        .filter((p): p is GamePlayer => p !== undefined && p.user !== undefined); // Проверяем наличие user

    return {
        ...game,
        current_players: game.current_players + (playerExists ? 0 : 1),
        players: sortedPlayers,
    };
}