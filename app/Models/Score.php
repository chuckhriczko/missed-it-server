<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
// A player's best result in one Nearly Home campaign room at one difficulty.
class Score extends Model
{
    protected $fillable = ['user_id', 'room', 'difficulty', 'score', 'stars', 'game_version'];
    protected function casts(): array { return ['score' => 'integer', 'stars' => 'integer']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
