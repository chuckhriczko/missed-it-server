<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
// Nearly Home's anonymous play stats ("Play" notes on POST /api/v1/logs), kept so `stats:rooms` can find rooms that are
// too hard. One row per note: a clear or a leave. No player, device or address is stored.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('play_stats', function (Blueprint $table) {
            $table->id();
            $table->string('room', 32);
            $table->string('outcome', 12);
            $table->string('difficulty', 10);
            $table->unsignedSmallInteger('launches');
            $table->unsignedSmallInteger('misses');
            $table->unsignedSmallInteger('retries');
            $table->unsignedSmallInteger('hints');
            $table->boolean('kit');
            $table->unsignedInteger('seconds');
            $table->unsignedTinyInteger('stars')->nullable();
            $table->unsignedInteger('score')->nullable();
            $table->string('game_version', 20)->nullable();
            $table->string('environment', 12);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['room', 'difficulty']);
            $table->index('created_at');
        });
    }
    public function down(): void { Schema::dropIfExists('play_stats'); }
};
