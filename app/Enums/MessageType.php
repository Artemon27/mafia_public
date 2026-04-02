<?php

namespace App\Enums;

enum MessageType: string
{
    case CHAT = 'chat';
    case LOBBY = 'lobby';
    case SYSTEM = 'system';
    case ACTION = 'action';

    /**
     * Get the display name for the game type
     */
    public function getDisplayName(): string
    {
        return match ($this) {
            self::CHAT => 'Чат',
            self::LOBBY => 'Лобби',
            self::SYSTEM => 'Системное',
            self::ACTION => 'Действие',
        };
    }

    /**
     * Get the description for the game type
     */
    public function getDescription(): string
    {
        return match ($this) {
            self::CHAT => 'Общение в чате',
            self::LOBBY => 'Общение в лобби',
            self::SYSTEM => 'Системные сообщения',
            self::ACTION => 'Сообщения действий',
        };
    }

    /**
     * Get all game type values as array
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all game type display names as array
     */
    public static function displayNames(): array
    {
        return array_map(fn(MessageType $type) => $type->getDisplayName(), self::cases());
    }
}
