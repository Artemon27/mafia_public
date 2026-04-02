<?php

namespace App\Enums;

enum Role: string
{
    case UNASSIGNED = 'unassigned';
    case CITIZEN = 'citizen';
    case MAFIA = 'mafia';
    case MANIAC = 'maniac';
    case DOCTOR = 'doctor';
    case KOMISSAR = 'komissar';
    case SERGEANT = 'sergeant';
    /**
     * Get the display name for the role
     */
    public function getDisplayName(): string
    {
        return match ($this) {
            self::UNASSIGNED => 'Роль не назначена',
            self::CITIZEN => 'Гражданин',
            self::MAFIA => 'Мафиози',
            self::MANIAC => 'Маньяк',
            self::DOCTOR => 'Доктор',
            self::KOMISSAR => 'Комиссар',
            self::SERGEANT => 'Сержант',
        };
    }

    /**
     * Get the plural display name for the role (for counts)
     */
    public function getPluralDisplayName(): string
    {
        return match ($this) {
            self::UNASSIGNED => 'Неназначенных ролей',
            self::CITIZEN => 'Граждан',
            self::MAFIA => 'Мафиози',
            self::MANIAC => 'Маньяк',
            self::DOCTOR => 'Доктор',
            self::KOMISSAR => 'Комиссар',
            self::SERGEANT => 'Сержант',
        };
    }

    /**
     * Get the win message for the role
     */
    public function getWinMessage(): string
    {
        return match ($this) {
            self::UNASSIGNED => 'Игра продолжается',
            self::CITIZEN => 'Победили Граждане',
            self::MAFIA => 'Победила Мафия',
            self::MANIAC => 'Победил Маньяк'
        };
    }

    /**
     * Get the role description for players
     */
    public function getDescription(): string
    {
        return match ($this) {
            self::UNASSIGNED => 'Роль не назначена.',
            self::CITIZEN => 'Вы мирный житель. Днем голосуйте за изгнание подозрительных. Цель: изгнать всю мафию.',
            self::MAFIA => 'Вы мафиози. Ночью выбирайте жертву для убийства. Цель: уничтожить всех граждан.',
            self::MANIAC => 'Вы маньяк. Ночью выбирайте жертву для убийства. Цель: остаться единственным выжившим.',
            self::DOCTOR => 'Вы доктор. Ночью выбирайте игрока для лечения. Цель: помочь гражданам победить мафию.',
            self::KOMISSAR => 'Вы комиссар. Ночью проверяйте игроков на принадлежность к мафии. Цель: вычислить всех мафиози.',
            self::SERGEANT => 'Вы сержант. Ночью не можете совершать действий. Вы становитесь комиссаром после его смерти. Цель: вычислить всех мафиози.',
        };
    }

    /**
     * Get roles that can perform night actions
     */
    public static function getNightActiveRoles(): array
    {
        return [
            self::MAFIA,
            self::MANIAC,
            self::DOCTOR,
            self::KOMISSAR,
        ];
    }

    /**
     * Check if this role can perform night actions
     */
    public function canPerformNightAction(): bool
    {
        return in_array($this, self::getNightActiveRoles());
    }

    /**
     * Get all role values as array
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all role display names as array
     */
    public static function displayNames(): array
    {
        return array_map(fn(Role $role) => $role->getDisplayName(), self::cases());
    }

    /**
     * Check if role is assigned (not placeholder)
     */
    public function isAssigned(): bool
    {
        return $this !== self::UNASSIGNED;
    }
}
