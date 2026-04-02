<?php

namespace App\Resolvers;

use App\Enums\ActionType;
use App\Models\GamePlayer;
use App\Services\GameService;

class NightEffectResolver
{
    public function __construct(
        private GameService $gameService
    ) {}

    /**
     * Обрабатывает ночные эффекты и возвращает сообщения
     */
    public function resolveEffects(array $playerEffects): array
    {
        $messages = [];
        $deathsToProcess = [];
        $hasAnyAction = false;

        foreach ($playerEffects as $playerId => $effects) {
            $playerMessages = $this->resolvePlayerEffects($effects, $deathsToProcess);

            if (!empty($playerMessages['messages'])) {
                $messages = array_merge($messages, $playerMessages['messages']);
            }

            if ($playerMessages['has_action'] ?? false) {
                $hasAnyAction = true;
            }
        }

        if (!$hasAnyAction) {
            $messages[] = "Ночь прошла спокойно, никто не пострадал.";
        }

        return [
            'messages' => $messages,
            'deaths' => $deathsToProcess
        ];
    }

    /**
     * Обрабатывает эффекты для одного игрока
     */
    private function resolvePlayerEffects(array $effects, array &$deathsToProcess): array
    {
        $player = $effects['player'];
        $playerName = $player->user->name;
        $healAttempts = $effects['heal_attempts'];
        $checkAttempts = $effects['check_attempts'];

        // Определяем исход ночи для игрока, передавая все эффекты
        $outcome = $this->determineOutcome($effects);
        $result = [];

        switch ($outcome['result']) {
            case 'killed':
                $result['has_action'] = true;
                // Не убиваем сразу, добавляем в список для обработки GameService
                $deathType = $this->getDeathTypeFromAttackers($outcome['attackers']);
                $deathsToProcess[] = ['player' => $player, 'type' => $deathType];
                // Сообщение о смерти создаст GameService
                break;

            case 'saved_by_doctor':
                $result['has_action'] = true;
                $result['messages'][] = "{$playerName} был спасён доктором.";
                break;

            case 'saved_by_komissar':
                $result['has_action'] = true;
                $result['messages'][] = "Комиссар предотвратил убийство {$playerName}.";
                break;

            case 'saved_by_both':
                $result['has_action'] = true;
                $result['messages'][] = "{$playerName} был спасён доктором.";
                $result['messages'][] = "Комиссар также защищал {$playerName}.";
                break;

            case 'checked_only':
                $result['messages'][] = "Комиссар проверил {$playerName}.";
                break;

            case 'healed_only':
                $result['messages'][] = "{$playerName} был посещён доктором.";
                break;

            case 'multiple_attacks_partial_protection':
                $result['has_action'] = true;
                // Если защита недостаточна - игрок все равно умирает, но с упоминанием попытки спасения
                $deathType = $this->getDeathTypeFromAttackers($outcome['attackers']);
                $deathsToProcess[] = ['player' => $player, 'type' => $deathType];

                if ($healAttempts > 0) {
                    $result['messages'][] = "Доктор пытался спасти {$playerName}, но атака была слишком сильной.";
                }
                if ($checkAttempts > 0) {
                    $result['messages'][] = "Комиссар пытался защитить {$playerName}, но не смог предотвратить убийство.";
                }
                // Сообщение о смерти создаст GameService
                break;
        }

        return $result;
    }

    /**
     * Определяет исход ночи для игрока на основе всех эффектов
     */
    private function determineOutcome(array $effects): array
    {
        $killAttempts = $effects['kill_attempts'];
        $stabAttempts = $effects['stab_attempts'];
        $healAttempts = $effects['heal_attempts'];
        $checkAttempts = $effects['check_attempts'];

        $totalAttacks = $killAttempts + $stabAttempts;
        $totalProtection = $healAttempts + $checkAttempts;

        // Определяем типы атакующих
        $attackers = [];
        if ($killAttempts > 0) {
            $attackers[] = 'mafia';
        }
        if ($stabAttempts > 0) {
            $attackers[] = 'maniac';
        }

        // Нет атак
        if ($totalAttacks === 0) {
            if ($healAttempts > 0 && $checkAttempts > 0) {
                return ['result' => 'healed_and_checked', 'attackers' => []];
            } elseif ($healAttempts > 0) {
                return ['result' => 'healed_only', 'attackers' => []];
            } elseif ($checkAttempts > 0) {
                return ['result' => 'checked_only', 'attackers' => []];
            }
            return ['result' => 'no_action', 'attackers' => []];
        }

        // Есть атаки
        if ($totalProtection >= $totalAttacks) {
            // Защита достаточна
            if ($healAttempts > 0 && $checkAttempts > 0) {
                return ['result' => 'saved_by_both', 'attackers' => $attackers];
            } elseif ($healAttempts > 0) {
                return ['result' => 'saved_by_doctor', 'attackers' => $attackers]; // Приоритет доктору
            } elseif ($checkAttempts > 0) {
                return ['result' => 'saved_by_komissar', 'attackers' => $attackers];
            }
        } else {
            // Защита недостаточна
            if ($totalProtection > 0) {
                return ['result' => 'multiple_attacks_partial_protection', 'attackers' => $attackers];
            }
        }

        return ['result' => 'killed', 'attackers' => $attackers];
    }

    /**
     * Определяет тип смерти на основе атакующих
     */
    private function getDeathTypeFromAttackers(array $attackers): ActionType
    {
        if (in_array('mafia', $attackers) && in_array('maniac', $attackers)) {
            return ActionType::KILLED_BY_MAFIA_AND_MANIAC;
        } elseif (in_array('mafia', $attackers)) {
            return ActionType::KILL;
        } elseif (in_array('maniac', $attackers)) {
            return ActionType::STAB;
        }

        return ActionType::KILLED_AT_NIGHT; // Fallback
    }


}

