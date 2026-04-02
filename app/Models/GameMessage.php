<?php

namespace App\Models;

use App\Enums\GamePhase;
use App\Enums\MessageType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'game_id',
        'user_id',
        'message',
        'type',
        'phase',
        'is_private',
        'reply_to'
    ];

    protected $casts = [
        'phase' => GamePhase::class,
        'type' => MessageType::class,
        'is_private' => 'boolean',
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

    public function replyToUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reply_to');
    }
}
