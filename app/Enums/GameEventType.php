<?php

namespace App\Enums;

enum GameEventType: string
{
    case PLAYER_ACTION = 'player_action'; // Действия игроков (убийство, лечение и т.д.)
    case MESSAGE = 'message'; // Отправка сообщений в чат
    
    // Будущие типы:
    // case PHASE_CHANGE = 'phase_change';
    // case PLAYER_DEATH = 'player_death';
    // case NOMINATION = 'nomination';

    /**
     * Get the display name for the event type
     */
    public function getDisplayName(): string
    {
        return match ($this) {
            self::PLAYER_ACTION => 'Действие игрока',
            self::MESSAGE => 'Сообщение',
        };
    }
}
