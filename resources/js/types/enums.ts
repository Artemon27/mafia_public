export enum GameType {
    CLASSIC = 'classic',
    CUSTOM = 'custom',
}

export const GameTypeLabels = {
    [GameType.CLASSIC]: 'Обычная игра',
    [GameType.CUSTOM]: 'Кастомные роли',
} as const;

export const GameTypeDescriptions = {
    [GameType.CLASSIC]: 'Автоматическое распределение ролей по классическим правилам',
    [GameType.CUSTOM]: 'Настройте количество каждой роли самостоятельно',
} as const;

export enum Role {
    UNASSIGNED = 'unassigned',
    CITIZEN = 'citizen',
    MAFIA = 'mafia',
    MANIAC = 'maniac',
    DOCTOR = 'doctor',
    KOMISSAR = 'komissar',
    SERGANT = 'sergeant',
}

export const RoleLabels = {
    [Role.UNASSIGNED]: 'Роль не назначена',
    [Role.CITIZEN]: 'Гражданин',
    [Role.MAFIA]: 'Мафиози',
    [Role.MANIAC]: 'Маньяк',
    [Role.DOCTOR]: 'Доктор',
    [Role.KOMISSAR]: 'Комиссар',
    [Role.SERGANT]: 'Сержант',
} as const;

export enum GameStatus {
    WAITING = 'waiting',
    IN_PROGRESS = 'in_progress',
    FINISHED = 'finished',
}

export enum GamePhase {
    STARTING = 'starting',
    ROLE_SELECTION = 'role_selection',
    DAY = 'day',
    EVENING = 'evening',
    NIGHT = 'night',
}

export enum ActionType {
    VOTE = 'vote',
    KILL = 'kill',
    EXECUTE = 'execute',
    STAB = 'stab',
    HEAL = 'heal',
    CHECK = 'check',
    PARDON = 'pardon',
}