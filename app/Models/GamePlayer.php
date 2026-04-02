<?php

namespace App\Models;

use App\Enums\ActionType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Enums\Role;
use App\Enums\GamePhase;

class GamePlayer extends Model
{
    use HasFactory;

    protected $fillable = [
        'game_id',
        'user_id',
        'role',
        'start_role',
        'is_alive',
        'is_bot',
        'is_checked',
        'joined_at',
        'eliminated_at',
        'elimination_reason'
    ];

    protected $casts = [
        'role' => Role::class,
        'start_role' => Role::class,
        'is_alive' => 'boolean',
        'is_bot' => 'boolean',
        'is_checked' => 'boolean',
        'joined_at' => 'datetime',
        'eliminated_at' => 'datetime',
        'elimination_reason' => ActionType::class
    ];

    // Relationships
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actions(): HasMany
    {
        return $this->hasMany(GameAction::class, 'player_id');
    }

    public function targetedActions(): HasMany
    {
        return $this->hasMany(GameAction::class, 'target_id');
    }

    // Game mechanics
    public function canVoteDuringDay(): bool
    {
        return $this->is_alive && $this->game->phase === GamePhase::DAY;
    }

    public function canVoteDuringEvening(): bool
    {
        return $this->is_alive && $this->game->phase === GamePhase::EVENING;
    }

    public function canKillAtNight(): bool
    {
        return $this->is_alive &&
               $this->game->phase === GamePhase::NIGHT &&
               in_array($this->role, [Role::MAFIA, Role::MANIAC]);
    }

    public function eliminate(ActionType $reason): void
    {
        $this->update([
            'is_alive' => false,
            'eliminated_at' => now(),
            'elimination_reason' => $reason
        ]);

        // Обновляем счетчик живых игроков в игре
        $this->game->decrement('current_players');
    }

    public function getRoleDisplayName(): string
    {
        return $this->role->getDisplayName();
    }

    /**
     * Get the role enum instance
     */
    public function getRoleEnum(): Role
    {
        return $this->role;
    }

    /**
     * Check if player has a specific role
     */
    public function hasRole(Role $role): bool
    {
        return $this->role === $role;
    }

    /**
     * Check if player can perform night actions
     */
    public function canPerformNightAction(): bool
    {
        return $this->role->canPerformNightAction();
    }
}
