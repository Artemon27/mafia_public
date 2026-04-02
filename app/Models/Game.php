<?php

namespace App\Models;

use App\Enums\GamePhase;
use App\Enums\GameStatus;
use App\Enums\GameType;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Game extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'game_type',
        'with_bots',
        'choose_role',
        'creator_id',
        'status',
        'phase',
        'day_number',
        'max_players',
        'current_players',
        'total_players',
        'settings',
        'phase_started_at',
        'started_at',
        'finished_at',
        'winner',
        'nominated_player_id',
        'revision'
    ];

    protected $casts = [
        'status' => GameStatus::class,
        'phase' => GamePhase::class,
        'game_type' => GameType::class,
        'with_bots' => 'boolean',
        'choose_role' => 'boolean',
        'settings' => 'array',
        'phase_started_at' => 'datetime',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'revision' => 'integer',
        'total_players' => 'integer',
        'winner' => Role::class,
    ];

    // Relationships
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function players(): HasMany
    {
        return $this->hasMany(GamePlayer::class);
    }

    public function sortedPlayers(): Collection
    {
        return $this->players()->with('user')
            ->join('users', 'game_players.user_id', '=', 'users.id')
            ->orderByRaw('LOWER(users.name) ASC')
            ->orderBy('users.id', 'asc')
            ->select('game_players.*')
            ->get();
    }

    public function sortedPlayersTable(): Collection
    {
        return $this->players()
            ->join('users', 'game_players.user_id', '=', 'users.id')
            ->orderByRaw('LOWER(users.name) ASC')
            ->orderBy('users.id', 'asc')
            ->select('game_players.id')
            ->get();
    }

    public function alivePlayers(): HasMany
    {
        return $this->hasMany(GamePlayer::class)->where('is_alive', true);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(GameMessage::class);
    }

    /**
     * Получает сообщения, доступные для конкретного пользователя:
     * - Игровые публичные сообщения (game_id = this.id и is_private = false)
     * - Все приватные сообщения пользователя (is_private = true, любой game_id включая null)
     */
    public function messagesForUser(int $userId): HasMany
    {
        return $this->hasMany(GameMessage::class)
            ->with(['user', 'replyToUser'])
            ->where(function ($query) use ($userId) {
                $query->where(function ($gameQuery) {
                    // Игровые публичные сообщения этой игры
                    $gameQuery->where('game_id', $this->id)
                             ->where('is_private', false);
                })
                ->orWhere(function ($privateQuery) use ($userId) {
                    // Все приватные сообщения пользователя (из любых игр и лобби)
                    $privateQuery->where('is_private', true)
                                ->where(function ($userQuery) use ($userId) {
                                    $userQuery->where('user_id', $userId)  // Отправитель
                                             ->orWhere('reply_to', $userId);  // Получатель
                                });
                });
            })
            ->orderBy('created_at', 'asc');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(GameAction::class);
    }

    public function currentPhaseActions(): HasMany
    {
        return $this->hasMany(GameAction::class)
            ->where('round', $this->day_number)
            ->where('phase', $this->phase);
    }

    // Game logic methods
    public function canStart(): bool
    {
        return $this->status === GameStatus::WAITING &&
               $this->current_players >= 4 &&
               $this->current_players <= $this->max_players;
    }



    public function checkWinConditions(): Role
    {
        $alivePlayers = $this->alivePlayers()->get();
        $aliveRoles = $alivePlayers->pluck('role')->map(fn($role) => $role->value)->countBy();

        $citizens = $aliveRoles->get(Role::CITIZEN->value, 0);
        $doctor = $aliveRoles->get(Role::DOCTOR->value, 0);
        $mafia = $aliveRoles->get(Role::MAFIA->value, 0);
        $maniac = $aliveRoles->get(Role::MANIAC->value, 0);
        $komissar = $aliveRoles->get(Role::KOMISSAR->value, 0);

        // Мирные жители = граждане + доктор
        $peaceful = $citizens + $doctor + $komissar;

        // Маньяк побеждает, если остался один или с кем-то другим
        if ($maniac > 0 && ($mafia + $peaceful) <= 1) {
               return Role::MANIAC;
        }

        // Мафия побеждает, если остались только они или с одним мирным жителем
        if ($mafia > 0 && $maniac === 0 && $peaceful <= $mafia) {
            return Role::MAFIA;
        }

        // Граждане побеждают, если нет мафии и маньяка
        if ($mafia === 0 && $maniac === 0) {
            return Role::CITIZEN;
        }

        return Role::UNASSIGNED; // игра продолжается
    }

    protected static function boot()
    {
        parent::boot();

        // Обрабатываем удаление игры вручную (вместо cascade delete)
        static::deleting(function ($game) {
            // Удаляем связанные записи в правильном порядке
            $game->actions()->delete();
            $game->messages()->delete();
            $game->players()->delete();
        });
    }
}
