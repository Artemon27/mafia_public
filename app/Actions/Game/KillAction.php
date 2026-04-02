<?php

namespace App\Actions\Game;

use App\Services\GameBroadcastService;
use App\Enums\ActionType;
use App\Enums\GamePhase;
use App\Enums\Role;
use App\Models\Game;
use App\Models\GameAction;
use App\Models\GamePlayer;
use Illuminate\Support\Facades\DB;

class KillAction extends AbstractGameAction
{
    public function getActionType(): string
    {
        return ActionType::KILL->value;
    }

    public function getRequiredPhase(): GamePhase
    {
        return GamePhase::NIGHT;
    }

    public function requiresTarget(): bool
    {
        return true;
    }

    public function validate(Game $game, GamePlayer $player, ?GamePlayer $target = null): void
    {
        parent::validate($game, $player, $target);

        // Check if player is mafia
        if ($player->role !== Role::MAFIA) {
            throw new \Exception('Только мафия может убивать');
        }

        // Check if mafia already acted this night
        $existingAction = GameAction::where('game_id', $game->id)
            ->where('player_id', $player->id)
            ->where('action_type', ActionType::KILL)
            ->where('round', $game->day_number)
            ->where('phase', GamePhase::NIGHT)
            ->exists();

        if ($existingAction) {
            throw new \Exception('Мафия уже действовала этой ночью');
        }
    }

    public function execute(Game $game, GamePlayer $player, ?GamePlayer $target = null): void
    {
        $action = GameAction::create([
            'game_id' => $game->id,
            'player_id' => $player->id,
            'target_id' => $target->id,
            'action_type' => ActionType::KILL,
            'phase' => $game->phase,
            'round' => $game->day_number ?? 1,
            'performed_at' => now(),
        ]);

        // Send night action notification
        $this->sendSystemMessage($game, 'Мафиози выбрал свою цель...');

        $mafiaPlayers = $game->players()->where('role', Role::MAFIA)->get();

        foreach ($mafiaPlayers as $mafiaPlayer) {
            $this->sendSystemMessage($game, 'Мафиози ' . $player->user->name . ' хочет убить ' . $target->user->name, true, $mafiaPlayer->user_id);
            app(GameBroadcastService::class)->broadcastNightAction($game, $mafiaPlayer->user_id, $action, $player->id, $target->id);
        }
    }
}
