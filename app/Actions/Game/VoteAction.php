<?php

namespace App\Actions\Game;

use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Events\VoteActionEvent;
use App\Models\Game;
use App\Models\GameAction;
use App\Models\GamePlayer;
use App\Services\GameBroadcastService;

class VoteAction extends AbstractGameAction
{
    public function getActionType(): string
    {
        return ActionType::VOTE->value;
    }

    public function getRequiredPhase(): GamePhase
    {
        return GamePhase::DAY;
    }

    public function requiresTarget(): bool
    {
        return true;
    }

    public function validate(Game $game, GamePlayer $player, ?GamePlayer $target = null): void
    {
        parent::validate($game, $player, $target);

        // Check if player already voted in this round
        $existingVote = GameAction::where('game_id', $game->id)
            ->where('player_id', $player->id)
            ->where('action_type', ActionType::VOTE)
            ->where('round', $game->day_number)
            ->where('phase', GamePhase::DAY)
            ->exists();

        if ($existingVote) {
            throw new \Exception('Вы уже проголосовали в этом раунде');
        }
    }

    public function execute(Game $game, GamePlayer $player, ?GamePlayer $target = null): void
    {
        // Create the vote action
        $action = GameAction::create([
            'game_id' => $game->id,
            'player_id' => $player->id,
            'target_id' => $target->id,
            'action_type' => ActionType::VOTE,
            'phase' => $game->phase,
            'round' => $game->day_number ?? 1,
            'performed_at' => now(),
        ]);

        // Send notification
        $this->sendActionNotification($game, $player, 'проголосовал', $target);
        GameBroadcastService::markBroadcast();
        broadcast(new VoteActionEvent($game, $action));
    }
}
