<?php

namespace App\Enums;

enum ActionType: string
{
    case NONE = 'none';
    case VOTE = 'vote';
    case KILL = 'kill';
    case STAB = 'stab';
    case HEAL = 'heal';
    case CHECK = 'check';
    case EXECUTE = 'execute';
    case PARDON = 'pardon';
    case KILLED_AT_NIGHT = 'killed_at_night';
    case KILLED = 'killed';
    case KILLED_BY_MAFIA_AND_MANIAC = 'killed_by_mafia_and_maniac';

    /**
     * Get the display name for the action type
     */
    public function getDisplayName(): string
    {
        return match ($this) {
            self::NONE => 'Нет действия',
            self::VOTE => 'Голосование',
            self::KILL => 'Убийство',
            self::STAB => 'Зарезать',
            self::HEAL => 'Лечение',
            self::EXECUTE => 'Казнь',
            self::PARDON => 'Помилование',
            self::KILLED_AT_NIGHT => 'Убит ночью',
            self::KILLED => 'Убит',
            self::KILLED_BY_MAFIA_AND_MANIAC => 'Убит мафией и маньяком',
            self::CHECK => 'Проверка',
        };
    }

    /**
     * Get night action types
     */
    public static function getNightActions(): array
    {
        return [
            self::KILL,
            self::STAB,
            self::HEAL,
            self::CHECK,
        ];
    }

    /**
     * Get day action types
     */
    public static function getDayActions(): array
    {
        return [
            self::VOTE,
        ];
    }

    /**
     * Get evening action types
     */
    public static function getEveningActions(): array
    {
        return [
            self::EXECUTE,
            self::PARDON,
        ];
    }

    /**
     * Check if this action is a night action
     */
    public function isNightAction(): bool
    {
        return in_array($this, self::getNightActions());
    }

    /**
     * Check if this action is a day action
     */
    public function isDayAction(): bool
    {
        return in_array($this, self::getDayActions());
    }

    /**
     * Check if this action is an evening action
     */
    public function isEveningAction(): bool
    {
        return in_array($this, self::getEveningActions());
    }

    /**
     * Get all action type values as array
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get death message for elimination type
     */
    public function getDeathMessage(string $playerName, string $playerRole): string
    {
        return match ($this) {
            self::EXECUTE => "{$playerName} был казнен. Роль: {$playerRole}",
            self::KILL => "{$playerName} был убит мафией. Роль: {$playerRole}",
            self::STAB => "{$playerName} был зарезан маньяком. Роль: {$playerRole}",
            self::VOTE => "{$playerName} был изгнан голосованием. Роль: {$playerRole}",
            self::KILLED_AT_NIGHT => "{$playerName} был убит ночью. Роль: {$playerRole}",
            self::KILLED_BY_MAFIA_AND_MANIAC => "{$playerName} был убит мафией и зарезан маньяком. Роль: {$playerRole}",
            default => "{$playerName} покинул игру. Роль: {$playerRole}",
        };
    }

    /**
     * Get elimination reason for database
     */
    public function getEliminationReason(): string
    {
        return match ($this) {
            self::EXECUTE => 'executed',
            self::KILL => 'killed',
            self::STAB => 'stabbed',
            self::VOTE => 'voted',
            self::KILLED_AT_NIGHT => 'killed',
            self::KILLED_BY_MAFIA_AND_MANIAC => 'killed_by_both',
            default => 'eliminated',
        };
    }

    /**
     * Get actions that result in death
     */
    public static function getDeathActions(): array
    {
        return [
            self::EXECUTE,
            self::KILL,
            self::STAB,
            self::KILLED_AT_NIGHT,
            self::KILLED_BY_MAFIA_AND_MANIAC,
        ];
    }
}
