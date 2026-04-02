import type { route as routeFn } from 'ziggy-js';
import { Game, User } from './index';

declare global {
    const route: typeof routeFn;
    interface Window {
        Echo?: {
            channel: (channelName: string) => {
                listen: (event: string, callback: (data: any) => void) => void;
                stopListening: (event: string) => void;
            };
        };
    }

    // Event types for Echo
    export interface GameUpdatedEvent {
        game: Game;
    }

    export interface UserOnlineEvent {
        user: User;
    }

    export interface UserOfflineEvent {
        user: User;
    }
}

export {};
