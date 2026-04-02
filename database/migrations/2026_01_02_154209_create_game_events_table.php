<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('game_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained();
            $table->foreignId('player_id')->nullable()->constrained('game_players');
            $table->foreignId('target_id')->nullable()->constrained('game_players');
            $table->string('event_type'); // Enum: GameEventType
            $table->string('action_type')->nullable(); // ActionType для player_action событий
            $table->string('phase'); // GamePhase - фаза когда создано событие
            $table->integer('day_number'); // день игры
            $table->json('payload')->nullable(); // Дополнительные данные
            $table->string('status')->default('pending'); // Enum: GameEventStatus
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('created_at');
            $table->timestamp('applied_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();            
            $table->index(['game_id', 'status', 'phase', 'day_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_events');
    }
};
