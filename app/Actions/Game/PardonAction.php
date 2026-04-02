<?php

namespace App\Actions\Game;

use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Models\Game;
use App\Models\GameAction;
use App\Models\GamePlayer;
use Illuminate\Support\Facades\DB;

class PardonAction extends AbstractGameAction
{
    public function getActionType(): string
    {
        return ActionType::PARDON->value;
    }

    public function getRequiredPhase(): GamePhase
    {
        return GamePhase::EVENING;
    }

    public function requiresTarget(): bool
    {
        return false; // Pardon vote doesn't need target - it's about nominated player
    }

    public function validate(Game $game, GamePlayer $player, ?GamePlayer $target = null): void
    {
        parent::validate($game, $player, $target);

        // Check if there's a nominated player
        if (!$game->nominated_player_id) {
            throw new \Exception('Нет номинированного игрока для помилования');
        }

        // Check if player is the nominated one
        if ($game->nominated_player_id === $player->id) {
            throw new \Exception('Вы не можете голосовать за свою казнь');
        }

        // Check if player already voted in this evening
        $existingVote = GameAction::where('game_id', $game->id)
            ->where('player_id', $player->id)
            ->whereIn('action_type', [ActionType::EXECUTE, ActionType::PARDON])
            ->where('round', $game->day_number ?? 1)
            ->where('phase', GamePhase::EVENING)
            ->exists();

        if ($existingVote) {
            throw new \Exception('Вы уже проголосовали');
        }
    }

    public function execute(Game $game, GamePlayer $player, ?GamePlayer $target = null): void
    {
        DB::transaction(function () use ($game, $player) {
            // Create the pardon vote
            GameAction::create([
                'game_id' => $game->id,
                'player_id' => $player->id,
                'target_id' => null,
                'action_type' => ActionType::PARDON,
                'phase' => $game->phase,
                'round' => $game->day_number ?? 1,
                'performed_at' => now(),
            ]);

            // Send notification
            $this->sendActionNotification($game, $player, 'проголосовал за помилование');
        });
    }
}
