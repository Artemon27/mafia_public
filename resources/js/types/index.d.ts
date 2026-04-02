import { LucideIcon } from 'lucide-react';
import type { Config } from 'ziggy-js';
import { GameType, GameStatus, GamePhase, Role } from '@/types/enums';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    href: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

// Game types
export interface Game {
    id: number;
    name: string;
    game_type: GameType;
    with_bots: boolean;
    choose_role: boolean;
    creator_id: number;
    status: GameStatus;
    phase?: GamePhase;
    day_number?: number;
    max_players: number;
    current_players: number;
    total_players: number;
    revision: number;
    settings?: {
        available_roles_count?: number;
        taken_cards?: number[];
        selected_role?: number; // card_index
        custom_roles?: {
            mafia_count?: number;
            maniac_count?: number;
            doctor_count?: number;
            komissar_enabled?: boolean;
            sergeant_enabled?: boolean;
        };
        [key: string]: unknown;
    };
    phase_started_at?: string;
    phase_time_limit?: number;
    started_at?: string;
    finished_at?: string;
    winner?: 'citizens' | 'mafia' | 'maniac';
    nominated_player_id?: number;
    created_at: string;
    updated_at: string;
    creator: User;
    players: GamePlayer[];
    messages?: GameMessage[];
    actions?: GameAction[];
    chat_players?: Array<{
        id: number;
        name: string;
    }>;
}

export interface GamePlayer {
    id: number;
    game_id: number;
    user_id: number;
    role?: Role;
    is_checked: boolean;
    is_alive: boolean;
    is_bot: boolean;
    is_voted?: boolean;
    voted_for_id?: number;
    joined_at: string;
    eliminated_at?: string;
    elimination_reason?: 'voted' | 'killed' | 'executed' | 'stabbed';
    created_at: string;
    updated_at: string;
    user: User;
    game: Game;
    position?: number;
}

export interface GameMessage {
    id: number;
    game_id: number;
    user_id: number;
    message: string;
    type: 'chat' | 'system' | 'action';
    phase?: string;
    is_private?: boolean;
    reply_to?: number;
    created_at: string;
    updated_at: string;
    user: User;
    target_user?: User;
    game: Game;
}

export interface GameAction {
    id: number;
    game_id: number;
    player_id: number;
    target_id?: number;
    action_type: ActionType;
    phase: GamePhase;
    round: number;
    game?: Game;
    player?: {
        id: number;
        user: {
            id: number;
            name: string;
        };
    };
    target?: {
        id: number;
        user: {
            id: number;
            name: string;
        };
    } | null;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    ziggy: Config & { location: string };
    sidebarOpen: boolean;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}

// WebSocket Event Types
export interface PhaseChangedEvent {
    previousPhase: string | null;
    newPhase: GamePhase;
    dayNumber: number;
    phaseStartedAt: string;
    timeLimit: number;
    timestamp: string;
    revision: number;
}

// WebSocket Event Types
export interface GameStatusChangeEvent {
    status: GameStatus;
    timestamp: string;
    revision: number;
}

export interface GameNewPlayerJoinedEvent {
    player: GamePlayer;
    positions_table: Array<number>;
    timestamp: string;
    revision: number;
}

export interface GameNominatedPlayerEvent {
    nominated_player_id: number;
    timestamp: string;
    revision: number;
}

export interface EliminatePlayerEvent {
    game_id: number;
    player_id: number;
    player_role: Role;
    timestamp: string;
    revision: number;
}

export interface KomissarCheckEvent {
    target_id: number;
    target_role: Role;
    timestamp: string;
    revision: number;
}

export interface GameNightActionEvent {
    id: number;
    player_id: number;
    target_id: number;
    phase: GamePhase;
    round: number;
    action_type: ActionType;
    timestamp: string;
    revision: number;
}

export interface GameRoleSelectionEvent {
    game_id: number;
    total_players: number;
    taken_cards: number[];
    timestamp: string;
    revision: number;
}

export interface GameRoleSentEvent {
    player_id: number;
    player_role: Role;
    timestamp: string;
    revision: number;
}

export interface GameMessageSentEvent {
    message: GameMessage;
    timestamp: string;
    revision: number;
}

export interface GameCountdownEvent {
    game_id: number;
    phase: string;
    seconds_remaining: number;
    revision: number;
}

export interface VoteActionEvent {
    id: number;
    player_id: number;
    target_id: number;
    phase: GamePhase;
    round: number;
    timestamp: string;
    revision: number;
}

export interface GameUpdatedEvent {
    game: Game;
    timestamp: string;
}
