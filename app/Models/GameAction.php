<?php

namespace App\Models;

use App\Enums\ActionType;
use App\Enums\GamePhase;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameAction extends Model
{
    use HasFactory;

    protected $fillable = [
        'game_id',
        'player_id',
        'target_id',
        'action_type',
        'phase',
        'round',
        'performed_at'
    ];

    protected $casts = [
        'action_type' => ActionType::class,
        'phase' => GamePhase::class,
        'performed_at' => 'datetime'
    ];

    // Relationships
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'player_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'target_id');
    }
}
