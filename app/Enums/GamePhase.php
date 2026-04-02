<?php

namespace App\Enums;

enum GamePhase: string
{
    case STARTING = 'starting';
    case ROLE_SELECTION = 'role_selection';
    case DAY = 'day';
    case EVENING = 'evening';
    case NIGHT = 'night';
    case LOBBY = 'lobby';

    /**
     * Get the display name for the phase
     */
    public function getDisplayName(): string
    {
        return match ($this) {
            self::STARTING => 'Начало игры',
            self::ROLE_SELECTION => 'Выбор ролей',
            self::DAY => 'День',
            self::EVENING => 'Вечер',
            self::NIGHT => 'Ночь',
            self::LOBBY => 'Лобби',
        };
    }

    /**
     * Get the next phase in cycle
     */
    public function getNext(): self
    {
        return match ($this) {
            self::LOBBY => self::STARTING,
            self::STARTING => self::NIGHT, // Будет переопределено в ProcessGamePhasesJob
            self::ROLE_SELECTION => self::NIGHT,
            self::DAY => self::EVENING,
            self::EVENING => self::NIGHT,
            self::NIGHT => self::DAY,
        };
    }

    /**
     * Get allowed action types for this phase
     */
    public function getAllowedActions(): array
    {
        return match ($this) {
            self::LOBBY => [],
            self::STARTING => [], // В фазе старта нет действий
            self::ROLE_SELECTION => [], // В фазе выбора ролей нет обычных действий
            self::DAY => ActionType::getDayActions(),
            self::EVENING => ActionType::getEveningActions(),
            self::NIGHT => ActionType::getNightActions(),
        };
    }

    public function getTimeLimit(): int
    {
        return match ($this) {
            self::LOBBY => null,
            self::STARTING => 10,
            self::ROLE_SELECTION => 15,
            self::DAY => 30,
            self::EVENING => 15,
            self::NIGHT => 30,
        };
    }

    /**
     * Check if action type is allowed in this phase
     */
    public function allowsAction(ActionType $actionType): bool
    {
        return in_array($actionType, $this->getAllowedActions());
    }

    /**
     * Get all phase values as array
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
