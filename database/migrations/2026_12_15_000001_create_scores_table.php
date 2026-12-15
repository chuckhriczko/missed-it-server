<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
// Nearly Home's global leaderboards: each player's best score per campaign room and difficulty
// (POST /api/v1/scores), plus a switch to keep a player's name off the boards.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('room', 32);
            $table->string('difficulty', 10);
            $table->unsignedInteger('score');
            $table->unsignedTinyInteger('stars');
            $table->string('game_version', 20)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'room', 'difficulty']);
            $table->index(['room', 'difficulty', 'score']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->boolean('hidden_from_boards')->default(false));
    }
    public function down(): void
    {
        Schema::dropIfExists('scores');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('hidden_from_boards'));
    }
};
