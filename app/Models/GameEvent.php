<?php

namespace App\Models;

use App\Enums\ActionType;
use App\Enums\GameEventStatus;
use App\Enums\GameEventType;
use App\Enums\GamePhase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

class GameEvent extends Model
{
    protected $fillable = [
        'game_id',
        'player_id',
        'target_id',
        'event_type',
        'action_type',
        'phase',
        'day_number',
        'payload',
        'status',
        'cancellation_reason',
        'applied_at',
        'cancelled_at',
    ];

    protected $casts = [
        'event_type' => GameEventType::class,
        'action_type' => ActionType::class,
        'phase' => GamePhase::class,
        'status' => GameEventStatus::class,
        'payload' => 'array',
        'created_at' => 'datetime',
        'applied_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'day_number' => 'integer',
    ];

    /**
     * The attributes that should be visible in serialization.
     */
    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = null; // No updated_at column

    /**
     * Relationships
     */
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

    /**
     * Scopes
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', GameEventStatus::PENDING);
    }

    public function scopeApplied(Builder $query): Builder
    {
        return $query->where('status', GameEventStatus::APPLIED);
    }

    public function scopeCancelled(Builder $query): Builder
    {
        return $query->where('status', GameEventStatus::CANCELLED);
    }

    public function scopeForGame(Builder $query, int $gameId): Builder
    {
        return $query->where('game_id', $gameId);
    }

    public function scopeForPhase(Builder $query, GamePhase $phase): Builder
    {
        return $query->where('phase', $phase);
    }

    public function scopeForDayNumber(Builder $query, int $dayNumber): Builder
    {
        return $query->where('day_number', $dayNumber);
    }

    public function scopePlayerActions(Builder $query): Builder
    {
        return $query->where('event_type', GameEventType::PLAYER_ACTION);
    }

    /**
     * Helper methods
     */
    public function isPending(): bool
    {
        return $this->status === GameEventStatus::PENDING;
    }

    public function isApplied(): bool
    {
        return $this->status === GameEventStatus::APPLIED;
    }

    public function isCancelled(): bool
    {
        return $this->status === GameEventStatus::CANCELLED;
    }

    public function isPlayerAction(): bool
    {
        return $this->event_type === GameEventType::PLAYER_ACTION;
    }
}
