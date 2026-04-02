<?php

namespace App\Enums;

enum GameType: string
{
    case CLASSIC = 'classic';
    case CUSTOM = 'custom';

    /**
     * Get the display name for the game type
     */
    public function getDisplayName(): string
    {
        return match ($this) {
            self::CLASSIC => 'Обычная игра',
            self::CUSTOM => 'Кастомные роли',
        };
    }

    /**
     * Get the description for the game type
     */
    public function getDescription(): string
    {
        return match ($this) {
            self::CLASSIC => 'Автоматическое распределение ролей по классическим правилам',
            self::CUSTOM => 'Настройте количество каждой роли самостоятельно',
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
        return array_map(fn(GameType $type) => $type->getDisplayName(), self::cases());
    }

    /**
     * Check if this game type allows custom role configuration
     */
    public function allowsCustomRoles(): bool
    {
        return $this === self::CUSTOM;
    }
}
