<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'google_id',
        'avatar',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    protected static function boot()
    {
        parent::boot();

        // Обрабатываем удаление пользователя вручную (вместо cascade delete)
        static::deleting(function ($user) {
            // Удаляем связанные игры где пользователь создатель
            $user->createdGames()->delete();

            // Удаляем участие в играх
            $user->gamePlayers()->delete();

            // Удаляем сообщения
            $user->gameMessages()->delete();
        });
    }

    // Связи
    public function createdGames()
    {
        return $this->hasMany(Game::class, 'creator_id');
    }

    public function gamePlayers()
    {
        return $this->hasMany(GamePlayer::class);
    }

    public function gameMessages()
    {
        return $this->hasMany(GameMessage::class);
    }
}
