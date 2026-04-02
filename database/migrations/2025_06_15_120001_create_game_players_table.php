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
        Schema::create('game_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('games')->onDelete('restrict');
            $table->foreignId('user_id')->constrained('users')->onDelete('restrict');
            $table->string('role')->nullable();
            $table->string('start_role')->nullable();
            $table->boolean('is_alive')->default(true);
            $table->boolean('is_bot')->default(false);
            $table->boolean('is_checked')->default(false);
            $table->timestamp('joined_at');
            $table->timestamp('eliminated_at')->nullable();
            $table->string('elimination_reason')->nullable();
            $table->timestamps();

            $table->unique(['game_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_players');
    }
};
