<?php

namespace App\Enums;

enum GameEventStatus: string
{
    case PENDING = 'pending'; // Ожидает применения
    case APPLIED = 'applied'; // Применено
    case CANCELLED = 'cancelled'; // Отменено (фаза изменилась)

    /**
     * Get the display name for the event status
     */
    public function getDisplayName(): string
    {
        return match ($this) {
            self::PENDING => 'Ожидание',
            self::APPLIED => 'Применено',
            self::CANCELLED => 'Отменено',
        };
    }
}
