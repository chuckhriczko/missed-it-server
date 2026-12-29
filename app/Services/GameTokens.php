<?php
namespace App\Services;
use App\Http\Controllers\Api\PlayerController;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;
class GameTokens
{
    public const DAYS = 90;
    // A name-only player can't sign in again to get a new token: losing it costs them their name and scores. So theirs lasts
    // five years from the last renewal.
    public const PLAYER_DAYS = 1825;
    public function issue(User $user, string $name): NewAccessToken
    {
        if ($user->tokens()->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count() >= 10) {
            throw ValidationException::withMessages(['name' => 'You already have 10 active tokens. Revoke one before creating another.']);
        }
        return $user->createToken($name, ['puzzles:write'], now()->addDays($this->days($user)));
    }

    // Sanctum's own limit (config/sanctum.php) counts from created_at, so that moves along with expires_at.
    public function extend(PersonalAccessToken $token): PersonalAccessToken
    {
        $token->forceFill(['created_at' => now(), 'expires_at' => now()->addDays($this->days($token->tokenable))])->save();
        return $token;
    }

    private function days(User $user): int
    {
        return str_ends_with($user->email, '@'.PlayerController::EMAIL_DOMAIN) ? self::PLAYER_DAYS : self::DAYS;
    }
}
