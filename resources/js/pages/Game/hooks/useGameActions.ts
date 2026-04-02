import { useState, useCallback } from 'react';
import { Game, GamePlayer } from '@/types';
import { ActionType, GamePhase, Role } from '@/types/enums';

interface UseGameActionsReturn {
    // State
    selectedTarget: number | null;
    setSelectedTarget: (target: number | null) => void;
    localVotedInEvening: boolean;
    setLocalVotedInEvening: (voted: boolean) => void;
    localVotedInDay: boolean;
    setLocalVotedInDay: (voted: boolean) => void;
    localActedInNight: boolean;
    setLocalActedInNight: (acted: boolean) => void;
    
    // Функции проверки
    hasVotedInEvening: () => boolean;
    hasVotedInDay: () => boolean;
    hasActedInNight: () => boolean;
    canPlayerAct: () => boolean;
    canSeePlayerRole: (player: GamePlayer) => boolean;
    
    // Функции подсчета
    getVoteCount: (playerId: number) => number;
    getVoters: (playerId: number) => any[];
}

/**
 * Хук для управления действиями игрока в игре
 */
export function useGameActions(
    game: Game | undefined,
    currentPlayer: GamePlayer
): UseGameActionsReturn {
    // ========================================
    // State
    // ========================================
    const [selectedTarget, setSelectedTarget] = useState<number | null>(null);
    const [localVotedInEvening, setLocalVotedInEvening] = useState(false);
    const [localVotedInDay, setLocalVotedInDay] = useState(false);
    const [localActedInNight, setLocalActedInNight] = useState(false);

    // ========================================
    // Функции проверки
    // ========================================
    
    const hasVotedInEvening = useCallback(() => {
        if (!game || game.phase !== 'evening') return false;
        
        // Сначала проверяем локальное состояние (защита от race condition)
        if (localVotedInEvening) return true;
        
        // Затем проверяем actions с сервера
        if (!game.actions) return false;

        return game.actions.some(action =>
            action.player_id === currentPlayer.id &&
            action.phase === 'evening' &&
            (action.action_type === 'execute' || (action as any).action_type === 'pardon')
        );
    }, [game, currentPlayer.id, localVotedInEvening]);

    const hasVotedInDay = useCallback(() => {
        if (!game || game.phase !== GamePhase.DAY) return false;
        
        if (localVotedInDay) return true;

        if (!game.actions) return false;

        return game.actions.some(action =>
            action.player_id === currentPlayer.id &&
            action.phase === GamePhase.DAY &&
            action.round === game.day_number &&
            action.action_type === ActionType.VOTE
        );
    }, [game, currentPlayer.id, currentPlayer.is_voted, localVotedInDay]);

    const hasActedInNight = useCallback(() => {
        if (!game || game.phase !== GamePhase.NIGHT) return false;
        
        if (localActedInNight) return true;
        
        if (!game.actions) return false;

        return game.actions.some(action =>
            action.player_id === currentPlayer.id &&
            action.phase === GamePhase.NIGHT &&
            [ActionType.KILL, ActionType.STAB, ActionType.HEAL, ActionType.CHECK].includes(action.action_type)
        );
    }, [game, currentPlayer.id, localActedInNight]);

    const canPlayerAct = useCallback(() => {
        if (!game || !currentPlayer.is_alive) return false;

        if (game.phase === GamePhase.DAY) return currentPlayer.role !== undefined;
        if (game.phase === GamePhase.EVENING) return true;
        if (game.phase === GamePhase.NIGHT) {
            return [Role.MAFIA, Role.MANIAC, Role.DOCTOR, Role.KOMISSAR].includes(currentPlayer.role || Role.UNASSIGNED);
        }

        return false;
    }, [game, currentPlayer.is_alive, currentPlayer.role]);

    const canSeePlayerRole = useCallback((player: GamePlayer) => {
        // Полагаемся на бэкенд логику - если роль передана, значит её можно показать
        return !!(player.role && player.role !== Role.UNASSIGNED);
    }, []);

    // ========================================
    // Функции подсчета
    // ========================================
    
    const getVoteCount = useCallback((playerId: number) => {
        if (!game) return 0;

        const currentPhase = game.phase;

        // Ночью показываем счетчики только самому игроку для его целей
        if (currentPhase === GamePhase.NIGHT) {
            if (!game.actions) return 0;

            if (Role.MAFIA === currentPlayer.role) {
                return game.actions.filter(action =>
                    action.target_id === playerId &&
                    action.phase === GamePhase.NIGHT &&
                    action.action_type === ActionType.KILL
                ).length;
            }

            if ([Role.MANIAC, Role.DOCTOR, Role.KOMISSAR].includes(currentPlayer.role || Role.UNASSIGNED)) {
                const myActions = game.actions.filter(action =>
                    action.player_id === currentPlayer.id &&
                    action.target_id === playerId &&
                    action.phase === GamePhase.NIGHT &&
                    (action.action_type === ActionType.KILL || action.action_type === ActionType.STAB ||
                     action.action_type === ActionType.HEAL || action.action_type === ActionType.CHECK)
                );
                return myActions.length;
            }
            return 0;
        }

        // Для дневной фазы используем флаги is_voted и voted_for_id
        if (currentPhase === GamePhase.DAY) {
            if (!game.actions) return 0;
            return game.actions.filter(action =>
                action.target_id === playerId &&
                action.phase === GamePhase.DAY &&
                action.round === game.day_number &&
                action.action_type === ActionType.VOTE
            ).length ?? 0;
        }

        // Для вечерней фазы используем actions
        if (currentPhase === GamePhase.EVENING && game.actions) {
            return game.actions.filter(action =>
                action.target_id === playerId &&
                action.phase === GamePhase.EVENING &&
                action.action_type === ActionType.EXECUTE
            ).length;
        }

        return 0;
    }, [game, currentPlayer.id, currentPlayer.role]);

    const getVoters = useCallback((playerId: number) => {
        if (!game) return [];

        const currentPhase = game.phase;

        // Ночью показываем голосующих только самому игроку для его целей
        if (currentPhase === GamePhase.NIGHT) {
            if (!game.actions) return [];

            if (Role.MAFIA === currentPlayer.role) {
                return game.actions.filter(action =>
                    action.target_id === playerId &&
                    action.phase === GamePhase.NIGHT &&
                    action.action_type === ActionType.KILL
                );
            }

            if ([Role.MANIAC, Role.DOCTOR, Role.KOMISSAR].includes(currentPlayer.role || Role.UNASSIGNED)) {
                return game.actions.filter(action =>
                    action.player_id === currentPlayer.id &&
                    action.target_id === playerId &&
                    action.phase === GamePhase.NIGHT &&
                    (action.action_type === ActionType.KILL || action.action_type === ActionType.STAB ||
                     action.action_type === ActionType.HEAL || action.action_type === ActionType.CHECK)
                );
            }
            return [];
        }

        // Для дневной фазы используем флаги is_voted и voted_for_id
        if (currentPhase === GamePhase.DAY) {
            if (!game.actions) return [];
            return game.actions.filter(action =>
                    action.target_id === playerId &&
                    action.phase === GamePhase.DAY &&
                    action.round === game.day_number &&
                    action.action_type === ActionType.VOTE
                ).map(action => ({
                    player_id: action.player_id,
                    action_type: ActionType.VOTE,
                    player: action.player
                }));
        }

        // Для вечерней фазы используем actions
        if (currentPhase === GamePhase.EVENING && game.actions) {
            return game.actions.filter(action =>
                action.target_id === playerId &&
                action.phase === GamePhase.EVENING &&
                action.action_type === ActionType.EXECUTE
            );
        }

        return [];
    }, [game, currentPlayer.id, currentPlayer.role]);

    return {
        // State
        selectedTarget,
        setSelectedTarget,
        localVotedInEvening,
        setLocalVotedInEvening,
        localVotedInDay,
        setLocalVotedInDay,
        localActedInNight,
        setLocalActedInNight,
        
        // Функции
        hasVotedInEvening,
        hasVotedInDay,
        hasActedInNight,
        canPlayerAct,
        canSeePlayerRole,
        getVoteCount,
        getVoters,
    };
}
