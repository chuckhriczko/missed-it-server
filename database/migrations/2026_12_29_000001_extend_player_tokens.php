<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
// Players who joined while tokens lasted 90 days get the same five years as new ones (GameTokens::PLAYER_DAYS).
return new class extends Migration {
    public function up(): void
    {
        DB::table('personal_access_tokens')->where('tokenable_type', App\Models\User::class)->whereIn('tokenable_id', DB::table('users')->where('email', 'like', '%@players.missedit.invalid')->select('id'))
            ->update(['created_at' => now(), 'expires_at' => now()->addDays(1825)]);
    }
    // Nobody loses their name on a rollback, so the longer dates stay.
    public function down(): void {}
};
