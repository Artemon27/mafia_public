<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('game_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('games')->onDelete('restrict');
            $table->foreignId('player_id')->constrained('game_players')->onDelete('restrict');
            $table->foreignId('target_id')->nullable()->constrained('game_players')->onDelete('restrict');

            // Используем разные подходы для разных БД
            if (DB::getDriverName() === 'mysql') {
                $table->string('action_type');
                $table->string('phase');
            } else {
                // Для SQLite и других БД используем VARCHAR
                $table->string('action_type');
                $table->string('phase');
            }

            $table->integer('round'); // номер раунда
            $table->timestamp('performed_at');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_actions');
    }
};
