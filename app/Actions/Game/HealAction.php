<?php

namespace App\Actions\Game;

use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\Role;
use App\Models\Game;
use App\Models\GameAction;
use App\Models\GamePlayer;
use Illuminate\Support\Facades\DB;

class HealAction extends AbstractGameAction
{
    public function getActionType(): string
    {
        return ActionType::HEAL->value;
    }

    public function getRequiredPhase(): GamePhase
    {
        return GamePhase::NIGHT;
    }

    public function requiresTarget(): bool
    {
        return true;
    }

    protected function canTargetSelf(): bool
    {
        return false; // Doctor can't heal themselves
    }

    public function validate(Game $game, GamePlayer $player, ?GamePlayer $target = null): void
    {
        parent::validate($game, $player, $target);

        // Check if player is doctor
        if ($player->role !== Role::DOCTOR) {
            throw new \Exception('Только доктор может лечить');
        }

        // Check if doctor already acted this night
        $existingAction = GameAction::where('game_id', $game->id)
            ->where('player_id', $player->id)
            ->where('action_type', ActionType::HEAL)
            ->where('round', $game->day_number ?? 1)
            ->where('phase', GamePhase::NIGHT)
            ->exists();

        if ($existingAction) {
            throw new \Exception('Вы уже действовали этой ночью');
        }
    }

    public function execute(Game $game, GamePlayer $player, ?GamePlayer $target = null): void
    {
        DB::transaction(function () use ($game, $player, $target) {
            // Create the heal action
            GameAction::create([
                'game_id' => $game->id,
                'player_id' => $player->id,
                'target_id' => $target->id,
                'action_type' => ActionType::HEAL,
                'phase' => $game->phase,
                'round' => $game->day_number ?? 1,
                'performed_at' => now(),
            ]);

            // Send night action notification
            $this->sendSystemMessage($game, 'Доктор готовится лечить...');
        });
    }
}
