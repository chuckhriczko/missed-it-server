<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
// Nearly Home's anonymous progress steps, one row per step per install, so `stats:steps` can show where players stop.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('play_steps', function (Blueprint $table) {
            $table->id();
            $table->string('step', 32);
            $table->string('difficulty', 10)->nullable();
            $table->unsignedSmallInteger('rooms');
            $table->unsignedSmallInteger('stars');
            $table->string('game_version', 20)->nullable();
            $table->string('environment', 12);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['step', 'created_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('play_steps'); }
};
