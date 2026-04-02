<?php

namespace App\Enums;

enum GameStatus: string
{
    case WAITING = 'waiting';
    case IN_PROGRESS = 'in_progress';
    case FINISHED = 'finished';

    /**
     * Get the display name for the status
     */
    public function getDisplayName(): string
    {
        return match ($this) {
            self::WAITING => 'Ожидание игроков',
            self::IN_PROGRESS => 'В процессе',
            self::FINISHED => 'Завершена',
        };
    }

    /**
     * Check if game can be joined
     */
    public function canJoin(): bool
    {
        return $this === self::WAITING;
    }

    /**
     * Check if game can be started
     */
    public function canStart(): bool
    {
        return $this === self::WAITING;
    }

    /**
     * Get all status values as array
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
