<?php
namespace App\Services;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;
class GameTokens
{
    public const DAYS = 90;
    public function issue(User $user, string $name): NewAccessToken
    {
        if ($user->tokens()->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count() >= 10) {
            throw ValidationException::withMessages(['name' => 'You already have 10 active tokens. Revoke one before creating another.']);
        }
        return $user->createToken($name, ['puzzles:write'], now()->addDays(self::DAYS));
    }

    // Sanctum's own limit (config/sanctum.php) counts from created_at, so that moves along with expires_at.
    public function extend(PersonalAccessToken $token): PersonalAccessToken
    {
        $token->forceFill(['created_at' => now(), 'expires_at' => now()->addDays(self::DAYS)])->save();
        return $token;
    }
}
