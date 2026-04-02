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
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('game_type')->default('classic');
            $table->boolean('with_bots')->default(false);
            $table->boolean('choose_role')->default(false);
            $table->foreignId('creator_id')->constrained('users')->onDelete('restrict');
            $table->string('status')->default('waiting');
            $table->string('phase')->nullable();
            $table->integer('day_number')->default(1);
            $table->integer('max_players')->default(8);
            $table->integer('current_players')->default(0);
            $table->integer('total_players')->default(0);
            $table->json('settings')->nullable(); // для будущих настроек игры
            $table->unsignedBigInteger('nominated_player_id')->nullable()->constrained('game_players')->onDelete('set null');
            $table->timestamp('phase_started_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->string('winner')->nullable();
            $table->integer('revision')->default(0);
            $table->timestamps();
            $table->index('game_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('games');
    }
};
